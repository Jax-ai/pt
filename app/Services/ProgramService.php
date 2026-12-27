<?php

namespace App\Services;

use App\Models\Exercise;
use App\Models\NutritionTarget;
use App\Models\Phase;
use App\Models\PlannedWorkout;
use App\Models\User;
use App\Models\WorkoutTemplate;
use App\Support\CurrentAthlete;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Turns the current athlete's 7-day split + phase rules into a concrete planned workout for each day of their program.
 * Days that Claude or the athlete changed (is_custom) are never overwritten by regeneration.
 */
class ProgramService
{
    /** How each phase's set_mode adjusts the split's "as listed" sets. */
    public const SET_MODES = [
        'minus_one' => '1 fewer set than listed',
        'half' => 'half the sets, weights −10%, RIR 4 (deload)',
        'as_listed' => 'sets as listed; last isolation set to failure',
        'plus_iso' => '+1 set on exercises marked extra_set_in_intensification; first compound 4–6 reps; drop set or myo-reps on the last isolation set',
        'peak' => 'half the sets at the same heavy weights, RIR 2; the last 4 days of the program become: 2 × full-body pump, rest + walk, scan + pump',
    ];

    /** Kinds of split day: lifting, a lighter pump day, recovery (easy cardio + mobility), a cardio day, or rest. */
    public const DAY_TYPES = ['lift', 'pump', 'recovery', 'cardio', 'rest'];

    public function athlete(): User
    {
        return app(CurrentAthlete::class)->require();
    }

    public function hasProgram(): bool
    {
        return $this->athlete()->hasProgram();
    }

    /** Day 1. Without a program yet, today (so day numbers stay sensible). */
    public function start(): CarbonImmutable
    {
        $start = $this->athlete()->program_start;

        return $start ? CarbonImmutable::parse($start->toDateString()) : $this->today();
    }

    public function totalDays(): int
    {
        return (int) $this->athlete()->program_days;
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

    public function endDate(): CarbonImmutable
    {
        return $this->dateForDay(max(1, $this->totalDays()));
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
        $total = $this->totalDays();
        if (! $this->hasProgram()) {
            return [
                'has_program' => false, 'day' => 0, 'total' => 0, 'started' => false, 'finished' => false, 'progress' => 0, 'days_to_start' => 0,
                'days_left' => 0, 'phase' => null, 'next_phase' => null, 'start_date' => null, 'end_date' => null, 'week' => 0,
            ];
        }
        $day = $this->dayNumber($today);
        $phase = $this->phaseForDay(max(1, min($day, $total)));

        return [
            'has_program' => true,
            'day' => $day,
            'total' => $total,
            'started' => $day >= 1,
            'finished' => $day > $total,
            'progress' => max(0, min(1, ($day - 1) / $total)),
            'days_to_start' => $day < 1 ? 1 - $day : 0,
            'days_left' => max(0, $total - max($day, 0)),
            'phase' => $day >= 1 && $day <= $total ? $phase : null,
            'next_phase' => $phase ? Phase::where('start_day', '>', $phase->end_day)->orderBy('start_day')->first() : Phase::orderBy('start_day')->first(),
            'start_date' => $this->start(),
            'end_date' => $this->endDate(),
            'week' => $day >= 1 ? intdiv($day - 1, 7) + 1 : 0,
        ];
    }

    /**
     * Generate (or regenerate) planned workouts for a day range. Custom days are kept unless $force. Weights Claude set
     * by hand stay on exercises that keep their rep range, unless $keepCoachWeights is false.
     */
    public function generate(int $fromDay = 1, ?int $toDay = null, bool $force = false, bool $keepCoachWeights = true): int
    {
        if (! $this->hasProgram()) {
            return 0;
        }
        $toDay = min($toDay ?? $this->totalDays(), $this->totalDays());
        $count = 0;

        DB::transaction(function () use ($fromDay, $toDay, $force, $keepCoachWeights, &$count) {
            for ($day = max(1, $fromDay); $day <= $toDay; $day++) {
                $date = $this->dateForDay($day);
                $existing = PlannedWorkout::whereDate('date', $date->toDateString())->first();
                if ($existing && $existing->is_custom && ! $force) {
                    continue;
                }
                if ($existing && $existing->sessions()->where('status', '!=', 'abandoned')->exists() && ! $force) {
                    continue; // already trained this day; keep what was planned
                }
                $coachWeights = $keepCoachWeights && $existing ? $existing->exercises()->where('is_coach_weight', true)->get() : collect();
                $existing?->exercises()->delete();
                $workout = $this->buildDay($day, $existing);
                foreach ($coachWeights as $old) {
                    $workout->exercises->where('exercise_id', $old->exercise_id)->where('rep_min', $old->rep_min)->where('rep_max', $old->rep_max)
                        ->each->update(['target_weight' => $old->target_weight, 'is_coach_weight' => true]);
                }
                $count++;
            }
        });

        return $count;
    }

    public function buildDay(int $day, ?PlannedWorkout $workout = null): PlannedWorkout
    {
        $date = $this->dateForDay($day);
        $cycle = $this->cycleDay($day);
        $total = $this->totalDays();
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

        // Special days first. Peak week's last four days count back from the end of the program.
        if ($mode === 'peak' && $day >= $total - 3 && $day <= $total - 2) {
            $attrs = array_merge($attrs, ['title' => 'Light full-body pump', 'type' => 'pump', 'focus' => 'One exercise per muscle, 2 × 12–15', 'duration' => '40 min',
                'notes' => '+100 g carbs today (extra rice and oats). Salt and water unchanged.']);
            foreach (config('pt.peak_pump') as $slug) {
                $rows[] = ['slug' => $slug, 'sets' => 2, 'rep_min' => 12, 'rep_max' => 15, 'target_rir' => '2-3'];
            }
        } elseif ($mode === 'peak' && $day === $total - 1) {
            $attrs = array_merge($attrs, ['title' => 'Rest + 30 min walk', 'type' => 'rest', 'focus' => 'Normal intake; sleep 8+ hours', 'duration' => '30 min', 'notes' => '+100 g carbs. Sleep 8+ hours.']);
            $rows[] = ['slug' => 'walk', 'sets' => 1, 'minutes_min' => 30, 'minutes_max' => 30];
        } elseif ($mode === 'peak' && $day === $total) {
            $attrs = array_merge($attrs, ['title' => 'Day '.$total.': scan + photo pump', 'type' => 'scan', 'focus' => 'Body scan first thing, then a 20-min pump before photos', 'duration' => '20 min',
                'notes' => 'Scan in the morning after the toilet, before eating, drinking or training. Meal 1 with carbs after the scan.']);
            $rows[] = ['slug' => 'push-up', 'sets' => 3, 'rep_min' => 15, 'rep_max' => 20, 'target_rir' => '2'];
            $rows[] = ['slug' => 'band-pull-apart', 'sets' => 3, 'rep_min' => 20, 'rep_max' => 25, 'target_rir' => '2'];
            $rows[] = ['slug' => 'band-lateral-raise', 'sets' => 2, 'rep_min' => 20, 'rep_max' => 25, 'target_rir' => '2'];
        } elseif (in_array($cycle, $phase?->recovery_cycle_days ?? [], true)) {
            $attrs = array_merge($attrs, ['title' => 'Recovery (bike + mobility)', 'type' => 'recovery', 'focus' => 'Extra recovery day in '.$phase->name, 'duration' => '45 min']);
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
        $inProgram = $this->hasProgram() && $day >= 1 && $day <= $this->totalDays();
        $phase = $inProgram ? $this->phaseForDay($day) : null;
        $workout = PlannedWorkout::firstOrNew(['date' => CarbonImmutable::parse($date)->toDateString()]);

        return DB::transaction(function () use ($workout, $attrs, $exercises, $source, $day, $phase, $inProgram) {
            $workout->fill([
                'day_number' => $inProgram ? $day : null, 'cycle_day' => $inProgram ? $this->cycleDay($day) : null, 'phase_id' => $phase?->id,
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
                    'target_rir' => $e['rir'] ?? ($phase?->rir), 'target_weight' => isset($e['weight']) ? app(ProgressionService::class)->plannableWeight($ex, (float) $e['weight']) : null,
                    'rest_seconds' => $e['rest_seconds'] ?? $ex->defaultRest(), 'superset' => $e['superset'] ?? null,
                    'technique' => $e['technique'] ?? null, 'notes' => $e['notes'] ?? null,
                ]);
            }

            return $workout->fresh(['exercises.exercise']);
        });
    }

    /**
     * Define (or redefine) the athlete's whole program: start date and length, phases, the 7-day split and optionally
     * the strength-test protocol. Nutrition targets follow the phases. Every untrained, non-custom day is rebuilt;
     * trained and custom days are kept, and untrained program days outside the new date range are removed.
     *
     * @param  array{start: string, days: int, phases: list<array<string, mixed>>, split: list<array<string, mixed>>, strength_test?: ?list<array<string, mixed>>}  $program
     * @return array{start: string, end: string, days: int, phases: int, split_days: int, planned_days: int, removed_days: int}
     */
    public function define(array $program): array
    {
        $athlete = $this->athlete();
        $start = CarbonImmutable::parse($program['start'])->startOfDay();
        $days = (int) $program['days'];
        $phases = array_map(fn (array $p) => $this->normalisePhase($p), $program['phases']);
        $split = array_map(fn (array $t) => $this->normaliseTemplate($t), $program['split']);
        $this->validateProgram($days, $phases, $split);

        return DB::transaction(function () use ($athlete, $start, $days, $phases, $split, $program) {
            $athlete->forceFill(['program_start' => $start->toDateString(), 'program_days' => $days]);
            if (array_key_exists('strength_test', $program) && $program['strength_test'] !== null) {
                $athlete->strength_test = array_values(array_map(fn (array $row) => $this->normaliseTestLift($row), $program['strength_test']));
            }
            $athlete->save();

            $keys = array_column($phases, 'key');
            Phase::whereNotIn('key', $keys)->delete();
            foreach ($phases as $p) {
                Phase::updateOrCreate(['key' => $p['key']], $p + [
                    'start_date' => $start->addDays($p['start_day'] - 1)->toDateString(),
                    'end_date' => $start->addDays($p['end_day'] - 1)->toDateString(),
                ]);
            }

            WorkoutTemplate::whereNotIn('cycle_day', array_column($split, 'cycle_day'))->get()->each->delete();
            foreach ($split as $t) {
                $template = WorkoutTemplate::updateOrCreate(['cycle_day' => $t['cycle_day']], [
                    'weekday' => $start->addDays($t['cycle_day'] - 1)->format('D'), 'name' => $t['name'], 'type' => $t['type'],
                    'focus' => $t['focus'], 'duration' => $t['duration'], 'notes' => $t['notes'],
                ]);
                $this->fillTemplate($template, $t['exercises']);
            }

            // Nutrition follows the phases (targets Claude set by hand from a later date stay in force from then on).
            NutritionTarget::where('source', 'program')->delete();
            $previous = null;
            foreach (Phase::orderBy('start_day')->get() as $phase) {
                if ($phase->calories === null || ($previous && $previous->calories === $phase->calories && $previous->carbs === $phase->carbs)) {
                    continue;
                }
                NutritionTarget::create([
                    'effective_from' => $phase->start_date, 'calories' => $phase->calories, 'protein_min' => $phase->protein_min, 'protein_max' => $phase->protein_max,
                    'carbs' => $phase->carbs, 'fat_min' => $phase->fat_min, 'fat_max' => $phase->fat_max, 'reason' => 'Program: '.$phase->name, 'source' => 'program',
                ]);
                $previous = $phase;
            }

            // Untrained program days outside the new range go; kept days get their new day number and phase.
            $removed = 0;
            foreach (PlannedWorkout::where('source', 'program')->where('is_custom', false)->get() as $planned) {
                $day = $this->dayNumber($planned->date);
                if (($day < 1 || $day > $days) && ! $planned->sessions()->exists()) {
                    $planned->delete();
                    $removed++;
                }
            }
            foreach (PlannedWorkout::get() as $planned) {
                $day = $this->dayNumber($planned->date);
                $inRange = $day >= 1 && $day <= $days;
                $planned->update(['day_number' => $inRange ? $day : null, 'cycle_day' => $inRange ? $this->cycleDay($day) : null, 'phase_id' => $inRange ? $this->phaseForDay($day)?->id : null]);
            }

            return [
                'start' => $start->toDateString(), 'end' => $start->addDays($days - 1)->toDateString(), 'days' => $days,
                'phases' => count($phases), 'split_days' => count($split), 'planned_days' => $this->generate(1, keepCoachWeights: false), 'removed_days' => $removed,
            ];
        });
    }

    /**
     * Replace a split day's exercises.
     *
     * @param  list<array<string, mixed>>  $exercises
     */
    public function fillTemplate(WorkoutTemplate $template, array $exercises): void
    {
        $template->exercises()->delete();
        foreach (array_values($exercises) as $i => $e) {
            $slug = $e['exercise'] ?? $e['slug'] ?? '';
            [$repMin, $repMax] = self::parseRange(isset($e['reps']) ? (string) $e['reps'] : null, null, null);
            [$minMin, $minMax] = self::parseRange(isset($e['minutes']) ? (string) $e['minutes'] : null, null, null);
            $template->exercises()->create([
                'exercise_id' => ExerciseResolver::resolve((string) $slug)->id, 'position' => $i + 1, 'sets' => (int) ($e['sets'] ?? 3),
                'rep_min' => $repMin, 'rep_max' => $repMax, 'seconds' => isset($e['seconds']) ? (int) $e['seconds'] : null,
                'minutes_min' => $minMin, 'minutes_max' => $minMax, 'superset' => $e['superset'] ?? null,
                'extra_set_in_intensification' => (bool) ($e['extra_set_in_intensification'] ?? $e['extra'] ?? false), 'note' => $e['note'] ?? $e['notes'] ?? null,
            ]);
        }
    }

    /** @return array<string, mixed> */
    private function normalisePhase(array $p): array
    {
        [$proteinMin, $proteinMax] = isset($p['protein']) ? array_pad((array) $p['protein'], 2, null) : [$p['protein_min'] ?? null, $p['protein_max'] ?? null];
        [$fatMin, $fatMax] = isset($p['fat']) ? array_pad((array) $p['fat'], 2, null) : [$p['fat_min'] ?? null, $p['fat_max'] ?? null];

        return [
            'key' => (string) ($p['key'] ?? ''), 'name' => (string) ($p['name'] ?? ''),
            'start_day' => (int) ($p['start_day'] ?? 0), 'end_day' => (int) ($p['end_day'] ?? 0),
            'rir' => (string) ($p['rir'] ?? '2'), 'set_mode' => (string) ($p['set_mode'] ?? 'as_listed'),
            'recovery_cycle_days' => array_values(array_map('intval', (array) ($p['recovery_cycle_days'] ?? []))) ?: null,
            'is_deload' => (bool) ($p['is_deload'] ?? $p['deload'] ?? false), 'focus' => $p['focus'] ?? null, 'notes' => $p['notes'] ?? null,
            'calories' => isset($p['calories']) ? (int) $p['calories'] : null, 'carbs' => isset($p['carbs']) ? (int) $p['carbs'] : null,
            'protein_min' => $proteinMin !== null ? (int) $proteinMin : null, 'protein_max' => $proteinMax !== null ? (int) ($proteinMax ?: $proteinMin) : null,
            'fat_min' => $fatMin !== null ? (int) $fatMin : null, 'fat_max' => $fatMax !== null ? (int) ($fatMax ?: $fatMin) : null,
        ];
    }

    /** @return array{cycle_day: int, name: string, type: string, focus: ?string, duration: ?string, notes: ?string, exercises: list<array<string, mixed>>} */
    private function normaliseTemplate(array $t): array
    {
        return [
            'cycle_day' => (int) ($t['cycle_day'] ?? 0), 'name' => (string) ($t['name'] ?? ''), 'type' => (string) ($t['type'] ?? 'lift'),
            'focus' => $t['focus'] ?? null, 'duration' => $t['duration'] ?? null, 'notes' => $t['notes'] ?? null,
            'exercises' => array_values((array) ($t['exercises'] ?? [])),
        ];
    }

    /** @return array{slug: string, reps: string, rest: int, amrap?: bool, note?: string} */
    private function normaliseTestLift(array $row): array
    {
        $slug = ExerciseResolver::resolve((string) ($row['exercise'] ?? $row['slug'] ?? ''))->slug;
        $amrap = (bool) ($row['amrap'] ?? false) || strtoupper((string) ($row['reps'] ?? '')) === 'AMRAP';

        return array_filter([
            'slug' => $slug, 'reps' => $amrap ? 'AMRAP' : (string) ($row['reps'] ?? '8-12'), 'rest' => (int) ($row['rest'] ?? $row['rest_seconds'] ?? 180),
            'amrap' => $amrap ?: null, 'note' => $row['note'] ?? null,
        ], fn ($v) => $v !== null);
    }

    private function validateProgram(int $days, array $phases, array $split): void
    {
        $errors = [];
        if ($days < 7 || $days > 400) {
            $errors[] = 'days must be between 7 and 400.';
        }
        $taken = [];
        foreach ($phases as $p) {
            if ($p['key'] === '' || $p['name'] === '') {
                $errors[] = 'Every phase needs a key and a name.';
            }
            if ($p['start_day'] < 1 || $p['end_day'] < $p['start_day'] || $p['end_day'] > $days) {
                $errors[] = "Phase {$p['key']}: start_day/end_day must be within 1–{$days}.";
            }
            if (! isset(self::SET_MODES[$p['set_mode']])) {
                $errors[] = "Phase {$p['key']}: unknown set_mode '{$p['set_mode']}'. Use ".implode(', ', array_keys(self::SET_MODES)).'.';
            }
            $macros = array_filter([$p['protein_min'], $p['carbs'], $p['fat_min']], fn ($v) => $v !== null);
            if (($p['calories'] !== null || $macros) && ($p['calories'] === null || count($macros) < 3)) {
                $errors[] = "Phase {$p['key']}: give calories together with protein_min, carbs and fat_min (protein_max / fat_max are optional), or leave nutrition out.";
            }
            if (! preg_match('/^\d+(\.\d+)?(-\d+(\.\d+)?)?$/', $p['rir'])) {
                $errors[] = "Phase {$p['key']}: rir must look like \"2\" or \"1-2\".";
            }
            foreach (range(max(1, $p['start_day']), max(1, min($p['end_day'], $days))) as $day) {
                if (isset($taken[$day])) {
                    $errors[] = "Phases {$taken[$day]} and {$p['key']} overlap on day {$day}.";
                    break;
                }
                $taken[$day] = $p['key'];
            }
        }
        if (count(array_unique(array_column($phases, 'key'))) !== count($phases)) {
            $errors[] = 'Phase keys must be unique.';
        }
        foreach ($split as $t) {
            if ($t['cycle_day'] < 1 || $t['cycle_day'] > 7) {
                $errors[] = 'cycle_day must be 1–7 (day 1 is the program\'s start weekday).';
            }
            if ($t['name'] === '') {
                $errors[] = "Split day {$t['cycle_day']} needs a name.";
            }
            if (! in_array($t['type'], self::DAY_TYPES, true)) {
                $errors[] = "Split day {$t['cycle_day']}: type must be one of ".implode(', ', self::DAY_TYPES).'.';
            }
            foreach ($t['exercises'] as $e) {
                $slug = (string) ($e['exercise'] ?? $e['slug'] ?? '');
                try {
                    ExerciseResolver::resolve($slug);
                } catch (\Throwable) {
                    $errors[] = "Split day {$t['cycle_day']}: unknown exercise '{$slug}' (see list_exercises, or add it with upsert_exercise).";
                }
            }
        }
        if (count(array_unique(array_column($split, 'cycle_day'))) !== count($split)) {
            $errors[] = 'Each cycle_day can appear only once in the split.';
        }
        if ($errors) {
            throw ValidationException::withMessages(['program' => array_values(array_unique($errors))]);
        }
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
