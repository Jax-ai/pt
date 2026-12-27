<?php

namespace App\Services;

use App\Models\DailyLog;
use App\Models\Exercise;
use App\Models\Gym;
use App\Models\PlannedExercise;
use App\Models\PlannedWorkout;
use App\Models\SessionExercise;
use App\Models\SetLog;
use App\Models\WorkoutSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Every action writes straight to the database, so a locked phone, a dropped connection or a closed tab
 * never loses state: reopening the tracker picks up exactly where the session left off.
 */
class WorkoutService
{
    public function __construct(private ProgressionService $progression, private ProgramService $program) {}

    public function start(?PlannedWorkout $planned, ?int $gymId, ?float $bodyweight, ?string $title = null): WorkoutSession
    {
        if ($existing = WorkoutSession::active()) {
            return $existing;
        }
        $gymId = $gymId && Gym::whereKey($gymId)->exists() ? $gymId : null;

        return DB::transaction(function () use ($planned, $gymId, $bodyweight, $title) {
            $today = $this->program->today();
            $session = WorkoutSession::create([
                'planned_workout_id' => $planned?->id,
                'date' => $today->toDateString(),
                'title' => $title ?? $planned?->title ?? 'Workout',
                'gym_id' => $gymId,
                'bodyweight' => $bodyweight,
                'status' => 'active',
                'started_at' => now(),
            ]);
            $deload = (bool) $planned?->phase?->is_deload;

            foreach ($planned?->exercises()->with('exercise')->get() ?? [] as $pe) {
                $session->exercises()->create(['planned_exercise_id' => $pe->id, 'position' => $pe->position] + $this->prescribe($pe, $deload));
            }
            $first = $session->exercises()->orderBy('position')->first();
            $session->update(['current_session_exercise_id' => $first?->id]);

            if ($gymId) {
                Gym::whereKey($gymId)->update(['last_used_at' => now()]);
            }
            if ($bodyweight) {
                DailyLog::updateOrCreate(['date' => $today->toDateString()], ['weight' => $bodyweight]);
            }

            return $session->fresh();
        });
    }

    /**
     * What a planned exercise asks for, as the tracker stores it.
     *
     * @return array<string, mixed>
     */
    private function prescribe(PlannedExercise $pe, bool $deload, ?int $sessionId = null): array
    {
        $s = $this->progression->suggest($pe->exercise, $pe->rep_min, $pe->rep_max, $pe->target_rir, $pe->target_weight, $sessionId, $deload);

        return [
            'exercise_id' => $pe->exercise_id, 'target_sets' => $pe->sets, 'rep_min' => $pe->rep_min, 'rep_max' => $pe->rep_max,
            'seconds' => $pe->seconds, 'minutes_min' => $pe->minutes_min, 'minutes_max' => $pe->minutes_max, 'target_rir' => $pe->target_rir,
            'target_weight' => $s['weight'], 'rest_seconds' => $pe->rest_seconds,
            'superset' => $pe->superset, 'technique' => $pe->technique, 'plan_notes' => $pe->notes,
        ];
    }

    /**
     * The plan changed while the athlete is training: update the exercise in the running workout too, unless they
     * already started, skipped or swapped it. Returns whether it was updated.
     */
    public function applyPlanChange(PlannedExercise $pe): bool
    {
        $session = WorkoutSession::active();
        $se = $session?->exercises()->where('planned_exercise_id', $pe->id)->where('status', 'pending')->whereNull('replaced_exercise_id')
            ->whereDoesntHave('sets', fn ($q) => $q->whereNotNull('completed_at'))->first();

        return $se !== null && $se->update($this->prescribe($pe, (bool) $session->plannedWorkout?->phase?->is_deload, $session->id));
    }

    /**
     * Normalises a set as sent by the phone (strings from inputs, missing keys) into storable values.
     *
     * @param  array<string, mixed>  $data
     * @return array{weight: ?float, reps: ?int, duration_seconds: ?int, rir: ?float, is_failure: bool, technique: ?string, pain: ?int}
     */
    public function cleanSetData(array $data): array
    {
        $present = fn (string $key): bool => isset($data[$key]) && $data[$key] !== '';

        return [
            'weight' => $present('weight') ? (float) $data['weight'] : null,
            'reps' => $present('reps') ? (int) $data['reps'] : null,
            'duration_seconds' => $present('duration_seconds') ? (int) $data['duration_seconds'] : null,
            'rir' => $present('rir') ? (float) $data['rir'] : null,
            'is_failure' => (bool) ($data['is_failure'] ?? false),
            'technique' => $data['technique'] ?? null,
            'pain' => $present('pain') ? (int) $data['pain'] : ($present('knee_pain') ? (int) $data['knee_pain'] : null),
        ];
    }

    /**
     * Saves a set. $completedAt is when the athlete actually did it: a set that was logged offline and
     * synced minutes later keeps its real time, and the rest timer runs from then (or not at all if it is over).
     */
    public function logSet(SessionExercise $se, int $setNumber, array $data, ?CarbonInterface $completedAt = null): SetLog
    {
        $wasDone = $se->status === 'done';
        $session = $se->session;
        $completedAt = $this->clampToSession($session, $completedAt);
        $set = SetLog::updateOrCreate(
            ['session_exercise_id' => $se->id, 'set_number' => $setNumber],
            [
                'weight' => $data['weight'] ?? null,
                'reps' => $data['reps'] ?? null,
                'duration_seconds' => $data['duration_seconds'] ?? null,
                'rir' => $data['rir'] ?? null,
                'is_failure' => (bool) ($data['is_failure'] ?? false),
                'technique' => $data['technique'] ?? null,
                'pain' => $data['pain'] ?? null,
                'notes' => $data['notes'] ?? null,
                'completed_at' => $completedAt,
            ],
        );

        if ($setNumber > $se->target_sets) {
            $se->update(['target_sets' => $setNumber]);
        }
        if (isset($data['pain'])) {
            $se->update(['pain' => max((int) $se->pain, (int) $data['pain'])]);
        }

        // Editing an earlier set (or a retried request from the offline queue) must not move the session on.
        if (! $set->wasRecentlyCreated || $wasDone) {
            return $set;
        }

        $done = $se->sets()->whereNotNull('completed_at')->count();
        $rest = $se->rest_seconds ?? $se->exercise->defaultRest();

        if ($done >= $se->target_sets) {
            $se->update(['status' => 'done', 'completed_at' => $completedAt]);
        }

        // Only steer the athlete if they are on this exercise (or its superset): a set synced late from the
        // offline queue must not drag them back from an exercise they have moved on to.
        $linked = $se->superset ? $session->exercises()->where('superset', $se->superset)->pluck('id') : collect([$se->id]);
        $following = $linked->contains($session->current_session_exercise_id);
        $turn = $se->superset ? $this->supersetTurn($se, $done) : null;

        if ($turn['next'] ?? null) {
            if ($following) {
                $session->update(['current_session_exercise_id' => $turn['next']->id]);
            }
        } elseif ($done >= $se->target_sets && $following) {
            $this->advance($session, $se);
        }

        // Nothing left to rest for after the last set of the workout.
        $workoutDone = $session->exercises()->where('status', 'pending')->doesntExist();
        $restEndsAt = $completedAt->copy()->addSeconds($rest);
        if ($rest > 0 && ! $workoutDone && ($turn['rest'] ?? true) && $restEndsAt->isFuture()) {
            $session->update(['rest_started_at' => $completedAt, 'rest_ends_at' => $restEndsAt]);
        }

        return $set;
    }

    /**
     * Who goes next in a superset once $se has logged its set of round $round. A partner that still owes this
     * round goes straight away (no rest in between, the next one after $se in workout order). When the round
     * is complete the athlete rests, then starts the next round with the member that has the fewest sets
     * logged – normally the first one (A1). `next` is null when every member is finished.
     *
     * @return array{next: ?SessionExercise, rest: bool}
     */
    private function supersetTurn(SessionExercise $se, int $round): array
    {
        $pending = $se->session->exercises()->where('superset', $se->superset)->where('status', 'pending')
            ->withCount(['sets as logged_sets' => fn ($q) => $q->whereNotNull('completed_at')])->get();

        $behind = $pending->filter(fn (SessionExercise $m) => $m->id !== $se->id && $m->logged_sets < $round);
        if ($behind->isNotEmpty()) {
            return ['next' => $behind->first(fn (SessionExercise $m) => $m->position > $se->position) ?? $behind->first(), 'rest' => false];
        }

        return ['next' => $pending->sortBy([['logged_sets', 'asc'], ['position', 'asc']])->first(), 'rest' => true];
    }

    /** A client timestamp is trusted only within the session: never before it started, never in the future. */
    private function clampToSession(WorkoutSession $session, ?CarbonInterface $at): CarbonInterface
    {
        $now = now();
        if (! $at || $at->greaterThan($now)) {
            return $now;
        }
        if ($session->started_at && $at->lessThan($session->started_at)) {
            return $session->started_at->copy();
        }

        // Stored as local wall-clock time, so the instant must be expressed in the app's timezone.
        return $at->copy()->setTimezone($now->getTimezone());
    }

    public function unlogSet(SessionExercise $se, int $setNumber): void
    {
        $se->sets()->where('set_number', $setNumber)->delete();
        // Renumber so sets stay 1..n.
        foreach ($se->sets()->orderBy('set_number')->get() as $i => $s) {
            if ($s->set_number !== $i + 1) {
                $s->update(['set_number' => $i + 1]);
            }
        }
        if ($se->status === 'done') {
            $se->update(['status' => 'pending', 'completed_at' => null]);
        }
    }

    /** On to the next exercise that is still open. When there is none the workout is done, and so is any rest. */
    public function advance(WorkoutSession $session, ?SessionExercise $from = null): void
    {
        $current = $from ?? $session->exercises()->find($session->current_session_exercise_id);
        $next = $session->exercises()->where('status', 'pending')
            ->when($current, fn ($q) => $q->where('position', '>', $current->position))
            ->orderBy('position')->first()
            ?? $session->exercises()->where('status', 'pending')->orderBy('position')->first();
        $session->update(['current_session_exercise_id' => $next?->id] + ($next ? [] : ['rest_started_at' => null, 'rest_ends_at' => null]));
    }

    public function setCurrent(WorkoutSession $session, SessionExercise $se): void
    {
        if ($se->status === 'skipped') {
            $se->update(['status' => 'pending', 'skip_reason' => null]);
        }
        $session->update(['current_session_exercise_id' => $se->id]);
    }

    /** Move an exercise to sit right after the last finished one and make it current ("machine free – do this next"). */
    public function doNext(WorkoutSession $session, SessionExercise $se): void
    {
        $ordered = $session->exercises()->get()->reject(fn ($e) => $e->id === $se->id)->values();
        $insertAt = $ordered->search(fn ($e) => $e->status === 'pending' && $e->sets()->whereNotNull('completed_at')->doesntExist());
        $insertAt = $insertAt === false ? $ordered->count() : $insertAt;
        $ordered->splice($insertAt, 0, [$se]);
        $this->renumber($ordered);
        $this->setCurrent($session, $se->fresh());
    }

    public function move(WorkoutSession $session, SessionExercise $se, int $delta): void
    {
        $ordered = $session->exercises()->get()->values();
        $i = $ordered->search(fn ($e) => $e->id === $se->id);
        $j = max(0, min($ordered->count() - 1, $i + $delta));
        if ($i === $j) {
            return;
        }
        $item = $ordered->pull($i);
        $ordered = $ordered->values();
        $ordered->splice($j, 0, [$item]);
        $this->renumber($ordered);
    }

    /** @param iterable<SessionExercise> $ordered */
    private function renumber(iterable $ordered): void
    {
        foreach (collect($ordered)->values() as $i => $e) {
            if ($e->position !== $i + 1) {
                $e->update(['position' => $i + 1]);
            }
        }
    }

    /**
     * Swap an exercise for another (equipment taken, not available, pain…). The reason is stored so Claude can learn
     * which machines are busy or missing at which gym and adjust future plans.
     */
    public function replace(SessionExercise $se, Exercise $with, string $reason, ?string $notes = null): SessionExercise
    {
        $session = $se->session;
        $original = $se->replaced_exercise_id ?? $se->exercise_id;
        $s = $this->progression->suggest($with, $se->rep_min, $se->rep_max, $se->target_rir, null, $session->id, (bool) $session->plannedWorkout?->phase?->is_deload);

        if ($se->sets()->whereNotNull('completed_at')->exists()) {
            // Keep the sets already done; continue on the new exercise for the remaining sets.
            $doneSets = $se->sets()->whereNotNull('completed_at')->count();
            $remaining = max(1, $se->target_sets - $doneSets);
            $se->update(['status' => 'done', 'target_sets' => $doneSets, 'completed_at' => now()]);
            $session->exercises()->where('position', '>', $se->position)->increment('position');
            $new = $session->exercises()->create([
                'exercise_id' => $with->id, 'position' => $se->position + 1, 'target_sets' => $remaining,
                'rep_min' => $se->rep_min, 'rep_max' => $se->rep_max, 'seconds' => $se->seconds, 'minutes_min' => $se->minutes_min, 'minutes_max' => $se->minutes_max,
                'target_rir' => $se->target_rir, 'target_weight' => $s['weight'], 'rest_seconds' => $with->defaultRest() ?: $se->rest_seconds,
                'superset' => $se->superset, 'technique' => $se->technique, 'plan_notes' => $se->plan_notes,
                'replaced_exercise_id' => $original, 'replacement_reason' => $reason, 'replacement_notes' => $notes,
            ]);
            $session->update(['current_session_exercise_id' => $new->id]);

            return $new;
        }

        $se->update([
            'exercise_id' => $with->id, 'target_weight' => $s['weight'], 'rest_seconds' => $with->defaultRest() ?: $se->rest_seconds,
            'replaced_exercise_id' => $original === $with->id ? null : $original,
            'replacement_reason' => $original === $with->id ? null : $reason,
            'replacement_notes' => $original === $with->id ? null : $notes,
            'status' => 'pending',
        ]);
        $session->update(['current_session_exercise_id' => $se->id]);

        return $se->fresh();
    }

    public function skip(SessionExercise $se, string $reason, ?string $notes = null): void
    {
        $se->update(['status' => 'skipped', 'skip_reason' => $reason, 'feedback' => trim(($se->feedback ? $se->feedback."\n" : '').($notes ?? '')) ?: null]);
        $session = $se->session;
        if ($session->current_session_exercise_id === $se->id) {
            $this->advance($session);
        }
    }

    public function addExercise(WorkoutSession $session, Exercise $exercise, int $sets = 3, ?int $repMin = 8, ?int $repMax = 12): SessionExercise
    {
        $s = $this->progression->suggest($exercise, $repMin, $repMax, '1-2', null, $session->id, (bool) $session->plannedWorkout?->phase?->is_deload);
        $timed = $exercise->isTimed();

        return $session->exercises()->create([
            'exercise_id' => $exercise->id, 'position' => ($session->exercises()->max('position') ?? 0) + 1,
            'target_sets' => $timed && $exercise->measure === 'duration' ? 1 : $sets,
            'rep_min' => $timed ? null : $repMin, 'rep_max' => $timed ? null : $repMax,
            'seconds' => $exercise->measure === 'time' ? 45 : null,
            'minutes_min' => $exercise->measure === 'duration' ? 20 : null, 'minutes_max' => $exercise->measure === 'duration' ? 20 : null,
            'target_rir' => $timed ? null : '1-2', 'target_weight' => $s['weight'], 'rest_seconds' => $exercise->defaultRest(),
        ]);
    }

    public function finish(WorkoutSession $session, array $data): WorkoutSession
    {
        $summary = $this->summarise($session);
        $session->update([
            'status' => 'completed', 'finished_at' => now(), 'rest_ends_at' => null, 'rest_started_at' => null,
            'rating' => $data['rating'] ?? null, 'energy' => $data['energy'] ?? null, 'pain' => $data['pain'] ?? null,
            'notes' => $data['notes'] ?? null, 'summary' => $summary,
        ]);
        // Unstarted exercises count as skipped so the log is honest.
        $session->exercises()->where('status', 'pending')->whereDoesntHave('sets', fn ($q) => $q->whereNotNull('completed_at'))
            ->update(['status' => 'skipped', 'skip_reason' => DB::raw("COALESCE(skip_reason, 'not done')")]);
        $session->exercises()->where('status', 'pending')->update(['status' => 'done', 'completed_at' => now()]);

        return $session->fresh();
    }

    public function summarise(WorkoutSession $session): array
    {
        $session->load('exercises.sets', 'exercises.exercise');
        $sets = $session->exercises->flatMap->sets->whereNotNull('completed_at');
        $prs = [];
        foreach ($session->exercises as $se) {
            $best = $se->sets->whereNotNull('completed_at')->map(fn ($s) => $s->e1rm())->filter()->max();
            if (! $best) {
                continue;
            }
            $before = SetLog::query()
                ->join('session_exercises', 'session_exercises.id', '=', 'set_logs.session_exercise_id')
                ->join('workout_sessions', 'workout_sessions.id', '=', 'session_exercises.workout_session_id')
                ->where('session_exercises.exercise_id', $se->exercise_id)
                ->where('workout_sessions.id', '!=', $session->id)
                ->where('workout_sessions.status', 'completed')
                ->whereNotNull('set_logs.weight')->whereNotNull('set_logs.reps')
                ->get(['set_logs.*'])->map(fn ($s) => $s->e1rm())->filter()->max();
            if ($before && $best > $before) {
                $prs[] = ['exercise' => $se->exercise->name, 'e1rm' => $best, 'previous' => $before];
            }
        }

        return [
            'duration_min' => $session->durationMinutes(),
            'sets' => $sets->count(),
            'reps' => (int) $sets->sum('reps'),
            'volume_kg' => (int) round($sets->sum(fn ($s) => ($s->weight ?? 0) * ($s->reps ?? 0))),
            'exercises_done' => $session->exercises->where('status', 'done')->count(),
            'exercises_skipped' => $session->exercises->where('status', 'skipped')->count(),
            'replacements' => $session->exercises->whereNotNull('replaced_exercise_id')->count(),
            'prs' => $prs,
        ];
    }
}
