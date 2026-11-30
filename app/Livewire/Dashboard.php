<?php

namespace App\Livewire;

use App\Models\BodyScan;
use App\Models\CoachNote;
use App\Models\DailyLog;
use App\Models\PhotoAnalysis;
use App\Models\ProgressPhoto;
use App\Models\StrengthTest;
use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Services\StatsService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Dashboard')]
class Dashboard extends Component
{
    public ?string $weight = null;

    public function mount(): void
    {
        $today = app(ProgramService::class)->today()->toDateString();
        $this->weight = DailyLog::whereDate('date', $today)->value('weight');
    }

    public function saveWeight(): void
    {
        $this->validate(['weight' => 'required|numeric|between:30,250']);
        $today = app(ProgramService::class)->today()->toDateString();
        DailyLog::updateOrCreate(['date' => $today], ['weight' => $this->weight]);
        $this->dispatch('toast', message: 'Weight saved: '.$this->weight.' kg');
    }

    public function render(ProgramService $program, StatsService $stats)
    {
        $status = $program->status();
        $today = $program->today();
        $weights = $stats->weightSeries($program->start()->subDays(21));
        $latest = $stats->latestWeight();

        // Chart: daily weight, 7-day average, and the planned +0.3 kg/week line across the 100 days.
        $chartStart = $weights->first() ? min($weights->first()['date'], $program->start()->toDateString()) : $program->start()->subDays(14)->toDateString();
        $target = [];
        for ($d = \Carbon\CarbonImmutable::parse($chartStart); $d->lte($program->dateForDay(100)); $d = $d->addDays(7)) {
            $target[] = ['x' => $program->dayNumber($d), 'y' => $stats->targetWeightOn($d)];
        }

        return view('livewire.dashboard', [
            'status' => $status,
            'today' => $today,
            'workout' => $program->workoutFor($today),
            'tomorrow' => $program->workoutFor($today->addDay()),
            'active' => WorkoutSession::active(),
            'doneToday' => WorkoutSession::whereDate('date', $today->toDateString())->where('status', 'completed')->latest()->first(),
            'latest' => $latest,
            'targetWeight' => $stats->targetWeightOn($today),
            'advice' => $stats->calorieAdvice(),
            'adherence' => $stats->adherence(),
            'nutrition' => $stats->nutritionToday(),
            'scan' => $stats->scanProgress(),
            'strength' => $stats->strengthBoard()->take(6),
            'muscles' => $stats->setsPerMuscle(7),
            'warnings' => $stats->warnings(),
            'notes' => CoachNote::orderByDesc('pinned')->orderByDesc('date')->orderByDesc('id')->limit(3)->get(),
            'lastPhoto' => ProgressPhoto::orderByDesc('date')->first(),
            'lastAnalysis' => PhotoAnalysis::orderByDesc('date')->orderByDesc('id')->first(),
            'testDone' => StrengthTest::where('status', 'completed')->exists(),
            'nextScanDay' => $status['day'] < 50 ? 50 : 100,
            'chart' => [
                'weights' => $weights->map(fn ($w) => ['x' => $program->dayNumber($w['date']), 'y' => $w['weight']])->values(),
                'avg' => $weights->map(fn ($w) => ['x' => $program->dayNumber($w['date']), 'y' => $w['avg7']])->values(),
                'start' => $program->start()->toDateString(),
                'target' => $target,
            ],
            'scanCount' => BodyScan::count(),
        ]);
    }
}
