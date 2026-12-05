<?php

namespace App\Services\Strava;

use App\Models\DailyLog;
use App\Models\SessionExercise;
use App\Models\SetLog;
use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Support\Format;
use App\Support\StravaExercises;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Turns a finished workout into a Strava strength upload: the JSON document (sets with Strava exercise types,
 * which drive Strava's muscle map), an estimated calorie burn, a title and a description.
 */
class StravaWorkoutBuilder
{
    public function __construct(private readonly ProgramService $program) {}

    /**
     * @return array{
     *     name: string,
     *     description: string,
     *     document: array<string, mixed>,
     *     calories: int,
     *     elapsed_seconds: int,
     *     active_seconds: int,
     *     set_count: int,
     *     bodyweight: float,
     *     muscles: list<string>,
     *     exercises: list<array{name: string, strava_type: string, sets: int, summary: string}>
     * }
     */
    public function build(WorkoutSession $session): array
    {
        $session->loadMissing(['exercises.exercise', 'exercises.sets', 'plannedWorkout.phase']);
        $start = $this->startTime($session);
        $elapsed = $this->elapsedSeconds($session, $start);
        $performed = $session->exercises
            ->filter(fn (SessionExercise $se) => $se->sets->whereNotNull('completed_at')->isNotEmpty())
            ->values();

        $sets = [];
        $active = 0;
        $timedSeconds = 0;
        $timedKcalPerKgHour = 0.0;
        foreach ($performed as $se) {
            $type = StravaExercises::forExercise($se->exercise);
            $metOwn = $this->ownMet($se);
            foreach ($se->sets->whereNotNull('completed_at') as $set) {
                $seconds = $this->setSeconds($set);
                $active += $seconds;
                if ($metOwn !== null) {
                    $timedSeconds += $seconds;
                    $timedKcalPerKgHour += $metOwn * $seconds / 3600;
                }
                $setStart = $set->completed_at->copy()->subSeconds($seconds);
                $sets[] = array_filter([
                    'exercise_type' => $type,
                    'repetitions' => $set->reps,
                    'weight' => $set->weight !== null && $set->weight > 0 ? round($set->weight, 2) : null,
                    'duration' => $set->duration_seconds ?: null,
                    'start_time' => ($setStart->lt($start) ? $start : $setStart)->toIso8601String(),
                ], fn ($v) => $v !== null);
            }
        }
        usort($sets, fn ($a, $b) => strcmp($a['start_time'], $b['start_time']));
        $active = min($active, $elapsed);

        $bodyweight = $this->bodyweight($session);
        $deload = (bool) $session->plannedWorkout?->phase?->is_deload;
        $liftingMet = (float) config($deload ? 'pt.calories.deload_met' : 'pt.calories.lifting_met');
        $liftingHours = max(0, $elapsed - $timedSeconds) / 3600;
        $calories = (int) round($bodyweight * ($liftingMet * $liftingHours + $timedKcalPerKgHour));

        $muscles = $performed->flatMap(fn (SessionExercise $se) => $se->exercise->primary_muscles ?? [])
            ->map(fn ($m) => ucfirst($m))->unique()->values()->all();
        $exercises = $performed->map(fn (SessionExercise $se) => [
            'name' => $se->exercise->name,
            'strava_type' => StravaExercises::forExercise($se->exercise),
            'sets' => $se->sets->whereNotNull('completed_at')->count(),
            'summary' => $this->setSummary($se->sets->whereNotNull('completed_at')->values()),
        ])->all();

        $document = [
            'version' => '1.0',
            'start_time' => $start->toIso8601String(),
            'utc_offset' => $start->copy()->setTimezone(config('pt.timezone'))->getOffset(),
            'elapsed_time' => $elapsed,
            'active_time' => $active,
            'total_calories' => $calories,
            'creator' => ['name' => 'PT Coach'],
            'sets' => $sets,
        ];

        return [
            'name' => $this->name($session),
            'description' => $this->description($session, $exercises, $muscles, $calories),
            'document' => $document,
            'calories' => $calories,
            'elapsed_seconds' => $elapsed,
            'active_seconds' => $active,
            'set_count' => count($sets),
            'bodyweight' => $bodyweight,
            'muscles' => $muscles,
            'exercises' => $exercises,
        ];
    }

    public function name(WorkoutSession $session): string
    {
        $day = $this->program->dayNumber($session->date);

        return $session->title.($this->program->hasProgram() && $day >= 1 && $day <= $this->program->totalDays() ? ' · Day '.$day : '');
    }

    /**
     * @param  list<array{name: string, strava_type: string, sets: int, summary: string}>  $exercises
     * @param  list<string>  $muscles
     */
    private function description(WorkoutSession $session, array $exercises, array $muscles, int $calories): string
    {
        $summary = $session->summary ?? [];
        $lines = [];
        $phase = $session->plannedWorkout?->phase;
        $day = $this->program->dayNumber($session->date);
        if ($phase && $day >= 1) {
            $lines[] = 'Day '.$day.' of '.$this->program->totalDays().' · '.$phase->label().' · RIR '.$phase->rir;
        }
        $setCount = array_sum(array_column($exercises, 'sets'));
        $volume = (int) ($summary['volume_kg'] ?? 0);
        $lines[] = count($exercises).' exercises · '.$setCount.' sets'.($volume > 0 ? ' · '.number_format($volume).' kg lifted' : '');
        if ($muscles) {
            $lines[] = 'Muscles: '.implode(', ', $muscles);
        }
        $lines[] = '';
        foreach ($exercises as $e) {
            $lines[] = '• '.$e['name'].': '.$e['summary'];
        }
        foreach ($summary['prs'] ?? [] as $pr) {
            $lines[] = 'PR: '.$pr['exercise'].' e1RM '.Format::kg($pr['previous']).' → '.Format::kg($pr['e1rm']).' kg';
        }
        $lines[] = '';
        $lines[] = '≈ '.$calories.' kcal (estimated) · Logged with PT Coach';

        return trim(implode("\n", $lines));
    }

    /** "3 × 8, 8, 7 @ 60 kg" when the weight held, otherwise "60×8, 62.5×7"; timed sets as durations. */
    private function setSummary(Collection $sets): string
    {
        if ($sets->every(fn (SetLog $s) => $s->reps === null)) {
            $total = (int) $sets->sum('duration_seconds');

            return $sets->count() > 1 ? $sets->count().' × '.$this->humanSeconds((int) round($total / $sets->count())) : $this->humanSeconds($total);
        }
        $weights = $sets->pluck('weight')->unique();
        if ($weights->count() === 1) {
            $w = $weights->first();

            return $sets->count().' × '.$sets->pluck('reps')->implode(', ').($w ? ' @ '.Format::kg($w).' kg' : '');
        }

        return $sets->map(fn (SetLog $s) => ($s->weight ? Format::kg($s->weight).'×' : '').$s->reps)->implode(', ').' (kg×reps)';
    }

    private function humanSeconds(int $seconds): string
    {
        return $seconds >= 120 ? round($seconds / 60).' min' : $seconds.' s';
    }

    /** Cardio and mobility burn at their own rate; everything else (with the rests around it) at the lifting rate. */
    private function ownMet(SessionExercise $se): ?float
    {
        $exercise = $se->exercise;

        return match ($exercise->category) {
            'cardio' => (float) (config('pt.calories.exercise_mets')[$exercise->slug] ?? config('pt.calories.cardio_met')),
            'mobility' => (float) config('pt.calories.mobility_met'),
            default => null,
        };
    }

    private function setSeconds(SetLog $set): int
    {
        if ($set->duration_seconds) {
            return (int) $set->duration_seconds;
        }
        if ($set->reps) {
            return max(10, $set->reps * (int) config('pt.calories.seconds_per_rep'));
        }

        return 30;
    }

    private function startTime(WorkoutSession $session): CarbonInterface
    {
        if ($session->started_at) {
            return $session->started_at->copy();
        }
        $first = $session->exercises->flatMap->sets->whereNotNull('completed_at')->min('completed_at');

        return $first ? $first->copy() : $session->date->copy()->setTime(12, 0);
    }

    private function elapsedSeconds(WorkoutSession $session, CarbonInterface $start): int
    {
        $end = $session->finished_at
            ?? $session->exercises->flatMap->sets->whereNotNull('completed_at')->max('completed_at')
            ?? $start->copy()->addMinutes((int) ($session->summary['duration_min'] ?? 60));

        return max(60, (int) $start->diffInSeconds($end));
    }

    private function bodyweight(WorkoutSession $session): float
    {
        if ($session->bodyweight) {
            return (float) $session->bodyweight;
        }
        $logged = DailyLog::whereDate('date', '<=', $session->date->toDateString())->whereNotNull('weight')->orderByDesc('date')->value('weight');

        return (float) ($logged ?: $this->program->athlete()->start_weight ?: 70);
    }
}
