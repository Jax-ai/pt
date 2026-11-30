<?php

namespace App\Services;

use App\Models\Exercise;
use App\Models\Phase;
use App\Models\PlannedWorkout;
use App\Models\WorkoutTemplate;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Turns the 7-day split + phase rules into a concrete planned workout for each of the 100 days.
 * Days that Claude or the user changed (is_custom) are never overwritten by regeneration.
 */
class ProgramService
{
    public function start(): CarbonImmutable
    {
        return CarbonImmutable::parse(config('pt.program_start'));
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('pt.timezone'))->startOfDay();
    }

    public function dayNumber(CarbonInterface|string $date): int
    {
        $d = CarbonImmutable::parse($date instanceof CarbonInterface ? $date->toDateString() : $date);

        return (int) $this->start()->diffInDays($d, false) + 1;
    }

    public function dateForDay(int $day): CarbonImmutable
    {
        return $this->start()->addDays($day - 1);
    }

    public function cycleDay(int $dayNumber): int
    {
        return (($dayNumber - 1) % 7 + 7) % 7 + 1;
    }

    public function phaseForDay(int $day): ?Phase
    {
        return Phase::where('start_day', '<=', $day)->where('end_day', '>=', $day)->first();
    }

    public function phaseForDate($date): ?Phase
    {
        return $this->phaseForDay($this->dayNumber($date));
    }

    public function workoutFor($date): ?PlannedWorkout
    {
        $d = $date instanceof CarbonInterface ? $date->toDateString() : CarbonImmutable::parse($date)->toDateString();

        return PlannedWorkout::with(['exercises.exercise', 'phase', 'gym'])->whereDate('date', $d)->first();
    }

    public function status(): array
    {
        $today = $this->today();
        $day = $this->dayNumber($today);
        $total = config('pt.program_days');
        $phase = $this->phaseForDay(max(1, min($day, $total)));

        return [
            'day' => $day,
            'total' => $total,
            'started' => $day >= 1,
            'finished' => $day > $total,
            'progress' => max(0, min(1, ($day - 1) / $total)),
            'days_to_start' => $day < 1 ? 1 - $day : 0,
            'days_left' => max(0, $total - max($day, 0)),
            'phase' => $day >= 1 && $day <= $total ? $phase : null,
            'next_phase' => $phase ? Phase::where('start_day', '>', $phase->end_day)->orderBy('start_day')->first() : Phase::orderBy('start_day')->first(),
            'end_date' => $this->dateForDay($total),
            'week' => $day >= 1 ? intdiv($day - 1, 7) + 1 : 0,
        ];
    }

    /** Generate (or regenerate) planned workouts for a day range. Custom days are kept unless $force. */
    public function generate(int $fromDay = 1, ?int $toDay = null, bool $force = false): int
    {
        $toDay ??= config('pt.program_days');
        $count = 0;

        DB::transaction(function () use ($fromDay, $toDay, $force, &$count) {
            for ($day = max(1, $fromDay); $day <= $toDay; $day++) {
                $date = $this->dateForDay($day);
                $existing = PlannedWorkout::whereDate('date', $date->toDateString())->first();
                if ($existing && $existing->is_custom && ! $force) {
                    continue;
                }
                if ($existing && $existing->sessions()->where('status', '!=', 'abandoned')->exists() && ! $force) {
                    continue; // already trained this day; keep what was planned
                }
                $existing?->exercises()->delete();
                $this->buildDay($day, $existing);
                $count++;
            }
        });

        return $count;
    }

    public function buildDay(int $day, ?PlannedWorkout $workout = null): PlannedWorkout
    {
        $date = $this->dateForDay($day);
        $cycle = $this->cycleDay($day);
        $phase = $this->phaseForDay($day);
        $template = WorkoutTemplate::with('exercises.exercise')->where('cycle_day', $cycle)->first();
        $mode = $phase?->set_mode ?? 'as_listed';

        $attrs = [
            'date' => $date->toDateString(), 'day_number' => $day, 'cycle_day' => $cycle, 'phase_id' => $phase?->id,
            'workout_template_id' => $template?->id, 'title' => $template?->name ?? 'Rest', 'type' => $template?->type ?? 'rest',
            'focus' => $template?->focus, 'duration' => $template?->duration, 'notes' => null, 'source' => 'program', 'is_custom' => false, 'gym_id' => null,
        ];

        $rows = [];
        $rir = $phase?->rir ?? '2';
        $weightFactor = $phase?->is_deload ? 0.9 : 1.0;

        // Special days first.
        if ($mode === 'peak' && $day >= 97 && $day <= 98) {
            $attrs = array_merge($attrs, ['title' => 'Light full-body pump', 'type' => 'pump', 'focus' => 'One exercise per muscle, 2 × 12–15', 'duration' => '40 min',
                'notes' => '+100 g carbs today (extra rice and oats). Salt and water unchanged.']);
            foreach (config('pt.peak_pump') as $slug) {
                $rows[] = ['slug' => $slug, 'sets' => 2, 'rep_min' => 12, 'rep_max' => 15, 'target_rir' => '2-3'];
            }
        } elseif ($mode === 'peak' && $day === 99) {
            $attrs = array_merge($attrs, ['title' => 'Rest + 30 min walk', 'type' => 'rest', 'focus' => 'Normal intake; sleep 8+ hours', 'duration' => '30 min', 'notes' => '+100 g carbs. Sleep 8+ hours.']);
            $rows[] = ['slug' => 'walk', 'sets' => 1, 'minutes_min' => 30, 'minutes_max' => 30];
        } elseif ($mode === 'peak' && $day === 100) {
            $attrs = array_merge($attrs, ['title' => 'Day 100: scan + photo pump', 'type' => 'scan', 'focus' => 'Body scan first thing, then a 20-min pump before photos', 'duration' => '20 min',
                'notes' => 'Scan in the morning after the toilet, before eating, drinking or training. Meal 1 with carbs after the scan.']);
            $rows[] = ['slug' => 'push-up', 'sets' => 3, 'rep_min' => 15, 'rep_max' => 20, 'target_rir' => '2'];
            $rows[] = ['slug' => 'band-pull-apart', 'sets' => 3, 'rep_min' => 20, 'rep_max' => 25, 'target_rir' => '2'];
            $rows[] = ['slug' => 'band-lateral-raise', 'sets' => 2, 'rep_min' => 20, 'rep_max' => 25, 'target_rir' => '2'];
        } elseif ($cycle === 7 && in_array($phase?->key, ['foundation', 'deload_1'], true)) {
            $attrs = array_merge($attrs, ['title' => 'Recovery (bike + mobility)', 'type' => 'recovery', 'focus' => 'Second recovery day in Phase 1', 'duration' => '45 min']);
            foreach (config('pt.recovery_day_7') as $r) {
                [$a, $b] = array_map('intval', explode('-', $r['minutes']));
                $rows[] = ['slug' => $r['slug'], 'sets' => 1, 'minutes_min' => $a, 'minutes_max' => $b, 'note' => $r['note'] ?? null];
            }
        } elseif ($template) {
            $firstCompoundDone = false;
            foreach ($template->exercises as $te) {
                $ex = $te->exercise;
                $sets = $te->sets;
                $repMin = $te->rep_min;
                $repMax = $te->rep_max;
                $technique = null;
                $isLift = ! $ex->isTimed() && $ex->category === 'strength';

                if ($template->type !== 'recovery' && $te->minutes_min === null) {
                    $sets = match ($mode) {
                        'minus_one' => max(1, $sets - 1),
                        'half', 'peak' => max(1, (int) ceil($sets / 2)),
                        'plus_iso' => $sets + ($te->extra_set_in_intensification ? 1 : 0),
                        default => $sets,
                    };
                }
                if ($mode === 'plus_iso' && $isLift && $ex->isCompound() && ! $firstCompoundDone) {
                    [$repMin, $repMax] = [4, 6];
                    $firstCompoundDone = true;
                }
                if ($isLift && ! $ex->isCompound()) {
                    $technique = match ($mode) {
                        'as_listed' => 'Last set to failure',
                        'plus_iso' => 'Drop set or myo-reps on the last set',
                        default => null,
                    };
                }
                if ($mode === 'plus_iso' && $isLift && $ex->isCompound()) {
                    $technique = 'RIR 0–1 on the last set';
                }
                $rows[] = [
                    'slug' => $ex->slug, 'exercise' => $ex, 'sets' => $sets, 'rep_min' => $repMin, 'rep_max' => $repMax,
                    'seconds' => $te->seconds, 'minutes_min' => $te->minutes_min, 'minutes_max' => $te->minutes_max,
                    'target_rir' => $te->minutes_min || $te->seconds ? null : $rir, 'superset' => $te->superset, 'technique' => $technique, 'note' => $te->note,
                ];
            }
            if ($phase?->is_deload) {
                $attrs['notes'] = 'Deload: half the sets, weights 10% lighter, RIR 4.';
            } elseif ($mode === 'peak') {
                $attrs['notes'] = 'Peak week: half the sets, same heavy weights, RIR 2.';
            }
        }

        $workout ??= new PlannedWorkout;
        $workout->fill($attrs)->save();

        $targets = app(ProgressionService::class);
        foreach ($rows as $i => $r) {
            $ex = $r['exercise'] ?? Exercise::where('slug', $r['slug'])->first();
            if (! $ex) {
                continue;
            }
            $target = null;
            if (! $ex->isTimed() && ($r['rep_min'] ?? null)) {
                $target = $targets->programTargetWeight($ex, (int) $r['rep_min'], (int) $r['rep_max'], $r['target_rir'] ?? $rir, $weightFactor);
            }
            $workout->exercises()->create([
                'exercise_id' => $ex->id, 'position' => $i + 1, 'sets' => $r['sets'],
                'rep_min' => $r['rep_min'] ?? null, 'rep_max' => $r['rep_max'] ?? null, 'seconds' => $r['seconds'] ?? null,
                'minutes_min' => $r['minutes_min'] ?? null, 'minutes_max' => $r['minutes_max'] ?? null,
                'target_rir' => $r['target_rir'] ?? null, 'target_weight' => $target, 'rest_seconds' => $ex->defaultRest(),
                'superset' => $r['superset'] ?? null, 'technique' => $r['technique'] ?? null, 'notes' => $r['note'] ?? null,
            ]);
        }

        return $workout->fresh(['exercises.exercise']);
    }

    /**
     * Replace one day's workout with a custom one (from Claude or the user).
     *
     * @param  array<int, array{exercise: string, sets?: int, reps?: string, rep_min?: int, rep_max?: int, seconds?: int, minutes?: string, rir?: string, weight?: float, rest_seconds?: int, superset?: string, technique?: string, notes?: string}>  $exercises
     */
    public function setCustomWorkout(string $date, array $attrs, array $exercises, string $source = 'claude'): PlannedWorkout
    {
        $day = $this->dayNumber($date);
        $phase = $day >= 1 && $day <= config('pt.program_days') ? $this->phaseForDay($day) : null;
        $workout = PlannedWorkout::firstOrNew(['date' => CarbonImmutable::parse($date)->toDateString()]);

        return DB::transaction(function () use ($workout, $attrs, $exercises, $source, $day, $phase) {
            $workout->fill([
                'day_number' => $day >= 1 ? $day : null, 'cycle_day' => $day >= 1 ? $this->cycleDay($day) : null, 'phase_id' => $phase?->id,
                'title' => $attrs['title'] ?? $workout->title ?? 'Custom workout', 'type' => $attrs['type'] ?? 'custom',
                'focus' => $attrs['focus'] ?? null, 'duration' => $attrs['duration'] ?? null, 'notes' => $attrs['notes'] ?? null,
                'gym_id' => $attrs['gym_id'] ?? null, 'source' => $source, 'is_custom' => true,
            ])->save();
            $workout->exercises()->delete();
            foreach (array_values($exercises) as $i => $e) {
                $ex = ExerciseResolver::resolve($e['exercise']);
                [$repMin, $repMax] = self::parseRange($e['reps'] ?? null, $e['rep_min'] ?? null, $e['rep_max'] ?? null);
                [$minMin, $minMax] = self::parseRange($e['minutes'] ?? null, null, null);
                $workout->exercises()->create([
                    'exercise_id' => $ex->id, 'position' => $i + 1, 'sets' => $e['sets'] ?? 3, 'rep_min' => $repMin, 'rep_max' => $repMax,
                    'seconds' => $e['seconds'] ?? null, 'minutes_min' => $minMin, 'minutes_max' => $minMax,
                    'target_rir' => $e['rir'] ?? ($phase?->rir), 'target_weight' => $e['weight'] ?? null,
                    'rest_seconds' => $e['rest_seconds'] ?? $ex->defaultRest(), 'superset' => $e['superset'] ?? null,
                    'technique' => $e['technique'] ?? null, 'notes' => $e['notes'] ?? null,
                ]);
            }

            return $workout->fresh(['exercises.exercise']);
        });
    }

    public static function parseRange(?string $range, ?int $min, ?int $max): array
    {
        if ($range !== null && $range !== '') {
            $p = array_map('intval', preg_split('/\s*[-–]\s*/', trim($range)));

            return [$p[0], $p[1] ?? $p[0]];
        }

        return [$min, $max ?? $min];
    }
}
