<?php

namespace App\Livewire;

use App\Models\DailyLog;
use App\Models\Gym;
use App\Models\StrengthTest;
use App\Services\ProgramService;
use App\Services\StrengthTestService;
use App\Support\CurrentAthlete;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Strength test')]
class StrengthTestPage extends Component
{
    public ?int $gymId = null;

    public ?string $bodyweight = null;

    public ?array $lastResult = null;

    public ?int $viewId = null;

    public function mount(ProgramService $program): void
    {
        $this->gymId = Gym::orderByDesc('last_used_at')->value('id');
        $w = DailyLog::whereDate('date', $program->today()->toDateString())->value('weight');
        $this->bodyweight = $w ? (string) $w : null;
    }

    public function start(StrengthTestService $tests): void
    {
        $this->validate(['bodyweight' => 'nullable|numeric|between:30,250']);
        $tests->start($this->gymId, $this->bodyweight ? (float) $this->bodyweight : null);
    }

    public function log(int $entryId, $weight, $reps, $rir, $pain, ?string $machine, ?string $notes, StrengthTestService $tests): void
    {
        $test = $tests->active();
        abort_unless($test, 409);
        $entry = $test->entries()->with('exercise', 'test')->findOrFail($entryId);
        if (! is_numeric($reps)) {
            $this->dispatch('toast', message: 'Enter the reps', kind: 'error');

            return;
        }
        $r = $tests->logAttempt($entry, (float) ($weight ?: 0), (int) $reps, (float) ($rir ?? 0), is_numeric($pain) ? max(0, min(10, (int) $pain)) : null, $machine, $notes);
        $this->lastResult = ['entry' => $entry->exercise->name] + $r;
    }

    public function go(int $entryId): void
    {
        $test = app(StrengthTestService::class)->active();
        if ($test && $test->entries()->whereKey($entryId)->exists()) {
            $test->update(['current_entry_id' => $entryId]);
            $this->lastResult = null;
        }
    }

    public function skipEntry(int $entryId): void
    {
        $test = app(StrengthTestService::class)->active();
        $entry = $test?->entries()->findOrFail($entryId);
        $entry?->update(['status' => 'skipped']);
        $next = $test->entries()->where('status', 'pending')->orderBy('position')->first();
        $test->update(['current_entry_id' => $next?->id]);
    }

    public function skipRest(): void
    {
        app(StrengthTestService::class)->active()?->update(['rest_ends_at' => null]);
    }

    public function finish(StrengthTestService $tests, ?string $notes = null): void
    {
        if ($test = $tests->active()) {
            $tests->finish($test, $notes);
            $this->viewId = $test->id;
            $this->dispatch('toast', message: 'Test saved – working weights applied to the program');
        }
    }

    public function applyResults(int $id, StrengthTestService $tests): void
    {
        $n = $tests->apply(StrengthTest::findOrFail($id));
        $this->dispatch('toast', message: "Updated {$n} upcoming workouts with new weights");
    }

    public function render(StrengthTestService $tests)
    {
        $active = StrengthTest::with(['entries.exercise', 'entries.attempts', 'gym'])->where('status', 'active')->latest('id')->first();
        $history = StrengthTest::with('entries.exercise', 'entries.attempts')->where('status', 'completed')->orderByDesc('date')->get();
        $view = $this->viewId ? $history->firstWhere('id', $this->viewId) : $history->first();

        $athlete = app(CurrentAthlete::class)->require();

        return view('livewire.strength-test', [
            'athlete' => $athlete,
            'protocol' => $athlete->strengthTestProtocol(),
            'active' => $active,
            'current' => $active?->entries->firstWhere('id', $active->current_entry_id),
            'history' => $history,
            'view' => $view,
            'weights' => $view ? $tests->workingWeights($view) : [],
            'gyms' => Gym::orderByDesc('last_used_at')->get(),
            'serverNow' => now()->toIso8601String(),
        ]);
    }
}
