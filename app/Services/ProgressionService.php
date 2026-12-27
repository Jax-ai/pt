<?php

namespace App\Services;

use App\Models\Exercise;
use App\Models\SessionExercise;
use App\Models\SetLog;
use App\Models\StrengthTestEntry;
use App\Support\CurrentAthlete;
use App\Support\Format;
use App\Support\Strength;
use Illuminate\Support\Collection;

/**
 * Double progression (from the program):
 *  - Top of the rep range on every set at the target RIR → one step up (Exercise::progressionStep).
 *  - Within the range → same weight, beat at least one set by 1 rep.
 *  - Failed below the bottom of the range → drop about 5% (at least one step).
 * A weight in the plan always wins; the rule is then only shown as a hint.
 */
class ProgressionService
{
    /** @var array<int, float|null> */
    private array $e1rmCache = [];

    /** Best e1RM from the latest strength test (or derived from a related test lift). */
    public function testE1rm(Exercise $exercise): ?float
    {
        if (array_key_exists($exercise->id, $this->e1rmCache)) {
            return $this->e1rmCache[$exercise->id];
        }
        $direct = $this->latestTestEntry($exercise->id);
        $value = $direct?->best_e1rm;
        if (! $value && ($rule = config('pt.derived_e1rm.'.$exercise->slug))) {
            $src = Exercise::where('slug', $rule['from'])->first();
            $srcEntry = $src ? $this->latestTestEntry($src->id) : null;
            $value = $srcEntry?->best_e1rm ? round($srcEntry->best_e1rm * $rule['factor'], 1) : null;
        }

        return $this->e1rmCache[$exercise->id] = $value;
    }

    private function latestTestEntry(int $exerciseId): ?StrengthTestEntry
    {
        return StrengthTestEntry::where('exercise_id', $exerciseId)->whereNotNull('best_e1rm')
            ->join('strength_tests', 'strength_tests.id', '=', 'strength_test_entries.strength_test_id')
            ->orderByDesc('strength_tests.date')->orderByDesc('strength_test_entries.id')
            ->select('strength_test_entries.*')->first();
    }

    /** Starting weight for a planned set: e1RM ÷ (1 + (mid reps + upper RIR) / 30), rounded down to a weight that exists. */
    public function programTargetWeight(Exercise $exercise, int $repMin, int $repMax, ?string $rir, float $factor = 1.0): ?float
    {
        $e1rm = $this->testE1rm($exercise);
        if (! $e1rm) {
            return null;
        }
        $reps = (int) floor(($repMin + $repMax) / 2);
        [, $rirHigh] = Strength::rirRange($rir);
        $weight = Strength::workingWeight($e1rm * $factor, $reps, $rirHigh, $exercise->loadStep()) ?: null;
        $cap = $this->cap($exercise);

        return $weight !== null && $cap !== null ? min($weight, $exercise->availableWeight($cap['kg'])) : $weight;
    }

    /**
     * The current athlete's load cap for this exercise from a limitation (e.g. a wrist that can't press heavy).
     *
     * @return array{kg: float, joint: string}|null
     */
    public function cap(Exercise $exercise): ?array
    {
        return app(CurrentAthlete::class)->user()?->capFor($exercise);
    }

    /** A weight as it can be planned for the current athlete: one that exists and is within their cap. Null when 0. */
    public function plannableWeight(Exercise $exercise, float $weight): ?float
    {
        $cap = $this->cap($exercise);

        return $exercise->availableWeight($cap ? min($weight, $cap['kg']) : $weight) ?: null;
    }

    /** Sets from the most recent finished session of this exercise (excluding the given session). */
    public function lastPerformance(int $exerciseId, ?int $excludeSessionId = null): ?array
    {
        $se = SessionExercise::query()
            ->select('session_exercises.*')
            ->join('workout_sessions as ws', 'ws.id', '=', 'session_exercises.workout_session_id')
            ->where('session_exercises.exercise_id', $exerciseId)
            ->where('ws.status', '!=', 'abandoned')
            ->when($excludeSessionId, fn ($q) => $q->where('ws.id', '!=', $excludeSessionId))
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('set_logs')
                ->whereColumn('set_logs.session_exercise_id', 'session_exercises.id')->whereNotNull('set_logs.completed_at'))
            ->orderByDesc('ws.started_at')->orderByDesc('session_exercises.id')
            ->with(['sets' => fn ($q) => $q->whereNotNull('completed_at'), 'session'])
            ->first();
        if (! $se) {
            return null;
        }

        return [
            'date' => $se->session->date,
            'session_exercise' => $se,
            'sets' => $se->sets,
            'text' => $se->sets->map(fn (SetLog $s) => $s->duration_seconds && ! $s->reps
                ? Format::duration($s->duration_seconds)
                : Format::kg($s->weight).'×'.$s->reps.($s->is_failure ? '✕' : ''))->implode(', '),
        ];
    }

    /**
     * Weight for the next session: the planned weight if there is one, otherwise what the progression rule says.
     * When the two differ, `alt` holds the rule's weight.
     *
     * @return array{weight: float|null, reason: string, kind: string, alt?: float, alt_reason?: string}
     */
    public function suggest(Exercise $exercise, ?int $repMin, ?int $repMax, ?string $rir, ?float $planWeight, ?int $excludeSessionId = null, bool $deload = false): array
    {
        if ($exercise->isTimed()) {
            return ['weight' => null, 'reason' => '', 'kind' => 'none'];
        }

        return $this->applyCap($exercise, $this->progress($exercise, $repMin, $repMax, $rir, $planWeight, $excludeSessionId, $deload));
    }

    /**
     * A limitation's cap always wins over progression and over a planned weight.
     *
     * @param  array{weight: float|null, reason: string, kind: string, alt?: float, alt_reason?: string}  $suggestion
     * @return array{weight: float|null, reason: string, kind: string, alt?: float, alt_reason?: string}
     */
    private function applyCap(Exercise $exercise, array $suggestion): array
    {
        $cap = $this->cap($exercise);
        if (! $cap) {
            return $suggestion;
        }
        $limit = 'max '.Format::kg($cap['kg']).' kg for your '.strtolower($cap['joint']);
        if ($suggestion['weight'] === null) {
            return ['reason' => trim($suggestion['reason'].' ('.$limit.')')] + $suggestion;
        }
        $allowed = $exercise->availableWeight($cap['kg']);
        if (max($suggestion['weight'], $suggestion['alt'] ?? 0) > $allowed) {
            unset($suggestion['alt'], $suggestion['alt_reason']);
            if ($suggestion['weight'] < $allowed) {
                return $suggestion;
            }

            return ['weight' => $allowed, 'reason' => 'Capped: '.$limit.'. Add reps or slow the tempo instead of weight.', 'kind' => 'cap'] + $suggestion;
        }

        return $suggestion;
    }

    /** @return array{weight: float|null, reason: string, kind: string, alt?: float, alt_reason?: string} */
    private function progress(Exercise $exercise, ?int $repMin, ?int $repMax, ?string $rir, ?float $planWeight, ?int $excludeSessionId, bool $deload): array
    {
        $planWeight = $planWeight ? $exercise->availableWeight($planWeight) : null;
        $last = $this->lastPerformance($exercise->id, $excludeSessionId);
        if (! $last || $repMin === null) {
            if ($planWeight) {
                return ['weight' => $planWeight, 'reason' => 'Planned weight', 'kind' => 'plan'];
            }

            return ['weight' => null, 'reason' => $exercise->load_type === 'bodyweight' ? 'Bodyweight – add load once you reach the top of the range' : 'No history yet: find a weight that leaves '.($rir ?: '2–3').' reps in reserve', 'kind' => 'new'];
        }

        /** @var Collection<int, SetLog> $sets */
        $sets = $last['sets']->filter(fn ($s) => $s->reps !== null);
        $weight = (float) $sets->max('weight');
        $working = $sets->filter(fn ($s) => (float) $s->weight === $weight);
        [$rirLow] = Strength::rirRange($rir);
        $repMax ??= $repMin;

        $allTop = $working->count() > 0 && $working->every(fn ($s) => $s->reps >= $repMax && ! ($s->is_failure && $s->reps < $repMax));
        $failedBelow = $working->contains(fn ($s) => $s->reps < $repMin);

        if ($allTop && $sets->count() >= 1) {
            $next = $exercise->availableWeight($weight + $exercise->progressionStep());
            $res = ['weight' => $next, 'reason' => 'Hit the top of the range on every set → +'.Format::kg($exercise->progressionStep()).' kg'.(in_array($exercise->load_type, ['machine', 'cable']) ? ' (or one pin)' : ''), 'kind' => 'up'];
        } elseif ($failedBelow) {
            $step = $exercise->loadStep();
            $next = max(0, min(Strength::roundNearest($weight * 0.95, $step), $exercise->availableWeight($weight - $step)));
            $res = ['weight' => $next, 'reason' => 'Fell below '.$repMin.' reps last time → a little lighter', 'kind' => 'down'];
        } else {
            $res = ['weight' => $exercise->availableWeight($weight), 'reason' => 'Same weight – beat at least one set by 1 rep', 'kind' => 'hold'];
        }
        if ($deload && $res['weight']) {
            $res['weight'] = Strength::roundDown($res['weight'] * 0.9, $exercise->loadStep());
            $res['reason'] = 'Deload: 10% lighter than last time';
            $res['kind'] = 'deload';
        }
        // The day's plan has its own weight (from Claude or the program): that wins.
        if ($planWeight && abs($planWeight - $res['weight']) > 0.01) {
            return ['weight' => $planWeight, 'reason' => 'Planned weight', 'kind' => 'plan', 'alt' => $res['weight'], 'alt_reason' => $res['reason']];
        }

        return $res;
    }

    /** Per-session best e1RM for an exercise (for charts). */
    public function e1rmHistory(int $exerciseId, int $limit = 60): Collection
    {
        $rows = SetLog::query()
            ->join('session_exercises', 'session_exercises.id', '=', 'set_logs.session_exercise_id')
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_exercises.workout_session_id')
            ->where('session_exercises.exercise_id', $exerciseId)
            ->where('workout_sessions.status', '!=', 'abandoned')
            ->whereNotNull('set_logs.completed_at')->whereNotNull('set_logs.weight')->whereNotNull('set_logs.reps')
            ->orderBy('workout_sessions.date')
            ->get(['set_logs.*', 'workout_sessions.date as session_date']);

        return $rows->groupBy(fn ($r) => substr((string) $r->session_date, 0, 10))
            ->map(fn ($g, $date) => [
                'date' => $date,
                'e1rm' => $g->map(fn ($s) => $s->e1rm())->filter()->max(),
                'top_weight' => $g->max('weight'),
                'volume' => $g->sum(fn ($s) => $s->weight * $s->reps),
                'sets' => $g->count(),
            ])->values()->take(-$limit)->values();
    }
}
