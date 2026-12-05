<?php

namespace App\Livewire;

use App\Models\DailyLog;
use App\Models\Exercise;
use App\Models\Gym;
use App\Models\PlannedWorkout;
use App\Models\SessionExercise;
use App\Models\StrengthTest;
use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Services\ProgressionService;
use App\Services\Strava\StravaException;
use App\Services\Strava\StravaService;
use App\Services\StrengthTestService;
use App\Services\WorkoutService;
use App\Support\CurrentAthlete;
use App\Support\SwapReasons;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Train')]
class Tracker extends Component
{
    // Start screen
    public ?int $planId = null;

    public ?int $gymId = null;

    public ?string $bodyweight = null;

    public string $newGym = '';

    // Search (replace / add exercise sheets)
    public string $search = '';

    public function mount(ProgramService $program): void
    {
        $today = $program->today();
        $this->planId = PlannedWorkout::whereDate('date', $today->toDateString())->value('id');
        $this->gymId = Gym::orderByDesc('last_used_at')->value('id');
        $w = DailyLog::whereDate('date', $today->toDateString())->value('weight');
        $this->bodyweight = $w ? (string) $w : null;
    }

    private function session(): ?WorkoutSession
    {
        return WorkoutSession::active();
    }

    private function se(int $id): SessionExercise
    {
        $session = $this->session();
        abort_unless($session, 409, 'No active workout.');

        return $session->exercises()->with('exercise', 'session')->findOrFail($id);
    }

    public function addGym(): void
    {
        $this->validate(['newGym' => 'required|string|max:80']);
        $gym = Gym::create(['name' => trim($this->newGym), 'kind' => 'gym', 'equipment' => []]);
        $this->gymId = $gym->id;
        $this->newGym = '';
        $this->dispatch('toast', message: 'Added '.$gym->name.'. Ask Claude to fill in its equipment.');
    }

    public function start(WorkoutService $workouts)
    {
        $this->validate([
            'bodyweight' => 'nullable|numeric|between:30,250',
            'gymId' => ['nullable', Rule::exists('gyms', 'id')->where('user_id', app(CurrentAthlete::class)->id())],
        ]);
        $plan = $this->planId ? PlannedWorkout::with('phase')->find($this->planId) : null;
        $workouts->start($plan, $this->gymId, $this->bodyweight !== null && $this->bodyweight !== '' ? (float) $this->bodyweight : null, $plan ? null : 'Freestyle workout');
    }

    public function logSet(int $seId, int $n, array $data, WorkoutService $workouts): array
    {
        $workouts->logSet($this->se($seId), $n, $workouts->cleanSetData($data));

        return ['ok' => true];
    }

    public function unlogSet(int $seId, int $n, WorkoutService $workouts): void
    {
        $workouts->unlogSet($this->se($seId), $n);
    }

    public function addSet(int $seId): void
    {
        $se = $this->se($seId);
        $se->update(['target_sets' => $se->target_sets + 1, 'status' => 'pending']);
        $this->session()->update(['current_session_exercise_id' => $se->id]);
    }

    public function removeSet(int $seId, WorkoutService $workouts): void
    {
        $se = $this->se($seId);
        $logged = $se->sets()->whereNotNull('completed_at')->count();
        if ($se->target_sets <= max(1, $logged)) {
            return;
        }
        $se->update(['target_sets' => $se->target_sets - 1]);
        if ($logged > 0 && $logged >= $se->target_sets) {
            $se->update(['status' => 'done', 'completed_at' => now()]);
            $workouts->advance($this->session());
        }
    }

    public function replace(int $seId, int $exerciseId, string $reason, ?string $notes, WorkoutService $workouts): void
    {
        $se = $this->se($seId);
        $new = Exercise::findOrFail($exerciseId);
        $workouts->replace($se, $new, $reason, $notes);
        $this->search = '';
        $this->dispatch('toast', message: 'Swapped to '.$new->name);
    }

    public function skip(int $seId, string $reason, ?string $notes, WorkoutService $workouts): void
    {
        $workouts->skip($this->se($seId), $reason, $notes);
    }

    public function doNext(int $seId, WorkoutService $workouts): void
    {
        $workouts->doNext($this->session(), $this->se($seId));
    }

    public function move(int $seId, int $delta, WorkoutService $workouts): void
    {
        $workouts->move($this->session(), $this->se($seId), $delta);
    }

    public function setCurrent(int $seId, WorkoutService $workouts): void
    {
        $workouts->setCurrent($this->session(), $this->se($seId));
    }

    public function saveFeedback(int $seId, ?string $text): void
    {
        $this->se($seId)->update(['feedback' => trim((string) $text) ?: null]);
    }

    /** Pain (0–10) in the athlete's limited joint during this exercise. */
    public function savePain(int $seId, int $value): void
    {
        $this->se($seId)->update(['pain' => max(0, min(10, $value))]);
    }

    public function addExercise(int $exerciseId, WorkoutService $workouts): void
    {
        $se = $workouts->addExercise($this->session(), Exercise::findOrFail($exerciseId));
        $this->session()->update(['current_session_exercise_id' => $se->id]);
        $this->search = '';
    }

    public function adjustRest(int $seconds): void
    {
        $s = $this->session();
        if ($s?->rest_ends_at) {
            $end = $s->rest_ends_at->copy()->addSeconds($seconds);
            $s->update(['rest_ends_at' => $end->isPast() ? null : $end]);
        }
    }

    public function skipRest(): void
    {
        $this->session()?->update(['rest_ends_at' => null]);
    }

    /** A Strava failure never blocks finishing: the summary screen shows the error and a retry. */
    private function autoPostToStrava(WorkoutSession $session, StravaService $strava): void
    {
        $account = Auth::user()?->stravaAccount;
        if (! $account?->auto_post || ! $account->canPost()) {
            return;
        }
        try {
            $strava->post($session, $account);
        } catch (StravaException $e) {
            report($e);
        }
    }

    public function finish(?int $rating, ?int $energy, ?int $pain, ?string $notes, WorkoutService $workouts, StravaService $strava)
    {
        $s = $this->session();
        if (! $s) {
            return;
        }
        $pain = $pain === null ? null : max(0, min(10, $pain));
        $done = $workouts->finish($s, ['rating' => $rating, 'energy' => $energy, 'pain' => $pain, 'notes' => $notes]);
        if ($pain !== null) {
            DailyLog::updateOrCreate(['date' => $done->date->toDateString()], ['pain' => $pain]);
        }
        $this->autoPostToStrava($done, $strava);

        return $this->redirectRoute('history.show', ['session' => $done->id, 'finished' => 1], navigate: true);
    }

    public function abandon(): void
    {
        $this->session()?->update(['status' => 'abandoned', 'finished_at' => now(), 'rest_ends_at' => null]);
        $this->dispatch('toast', message: 'Workout discarded');
    }

    public function updateBodyweight(?string $value): void
    {
        $s = $this->session();
        if ($s && is_numeric($value)) {
            $s->update(['bodyweight' => (float) $value]);
            DailyLog::updateOrCreate(['date' => $s->date->toDateString()], ['weight' => (float) $value]);
        }
    }

    public function render(ProgramService $program, ProgressionService $progression, StrengthTestService $tests)
    {
        $athlete = app(CurrentAthlete::class)->require();
        $session = WorkoutSession::with(['exercises.exercise', 'exercises.sets', 'exercises.replacedExercise', 'gym', 'plannedWorkout.phase'])
            ->where('status', 'active')->latest('started_at')->first();

        $searchResults = collect();
        if (strlen(trim($this->search)) >= 2) {
            $q = trim($this->search);
            $searchResults = Exercise::where('name', 'like', "%{$q}%")
                ->orWhere('primary_muscles', 'like', "%{$q}%")->orderBy('name')->limit(15)->get();
        }

        if (! $session) {
            $today = $program->today();
            $options = PlannedWorkout::with('exercises.exercise')
                ->whereDate('date', '>=', $today->toDateString())->whereDate('date', '<=', $today->addDays(6)->toDateString())
                ->whereHas('exercises')->orderBy('date')->get();
            $gym = $this->gymId ? Gym::find($this->gymId) : null;
            $plan = $options->firstWhere('id', $this->planId) ?? ($this->planId ? PlannedWorkout::with('exercises.exercise')->find($this->planId) : null);

            return view('livewire.tracker-start', [
                'today' => $today,
                'options' => $options,
                'plan' => $plan,
                'gyms' => Gym::orderByDesc('last_used_at')->orderBy('name')->get(),
                'gym' => $gym,
                'missing' => $gym && $plan ? $plan->exercises->filter(fn ($pe) => ! $gym->supports($pe->exercise))->values() : collect(),
                'hasTest' => $tests->hasProtocol(),
                'testDone' => StrengthTest::where('status', 'completed')->exists(),
                'testActive' => StrengthTest::where('status', 'active')->exists(),
            ]);
        }

        $gym = $session->gym;
        $deload = (bool) $session->plannedWorkout?->phase?->is_deload;
        $info = [];
        foreach ($session->exercises as $se) {
            $last = $progression->lastPerformance($se->exercise_id, $session->id);
            $info[$se->id] = [
                'last' => $last,
                'suggest' => $progression->suggest($se->exercise, $se->rep_min, $se->rep_max, $se->target_rir, $se->target_weight, $session->id, $deload),
                'missing' => $gym ? $gym->missingFor($se->exercise) : [],
            ];
        }
        $current = $session->exercises->firstWhere('id', $session->current_session_exercise_id);

        return view('livewire.tracker', [
            'session' => $session,
            'current' => $current,
            'info' => $info,
            'gym' => $gym,
            'searchResults' => $searchResults,
            'athlete' => $athlete,
            'reasons' => SwapReasons::options($athlete),
            'serverNow' => now()->toIso8601String(),
            'doneCount' => $session->exercises->whereIn('status', ['done', 'skipped'])->count(),
        ]);
    }
}
