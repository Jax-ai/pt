<?php

namespace App\Livewire;

use App\Models\BodyScan;
use App\Models\CoachNote;
use App\Models\DailyLog;
use App\Models\Phase;
use App\Models\PhotoAnalysis;
use App\Models\ProgressPhoto;
use App\Models\StrengthTest;
use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Services\StatsService;
use App\Services\StrengthTestService;
use Carbon\CarbonImmutable;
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

    public function render(ProgramService $program, StatsService $stats, StrengthTestService $tests)
    {
        $athlete = $program->athlete();
        $status = $program->status();
        $today = $program->today();
        $weights = $stats->weightSeries($program->start()->subDays(21));
        $latest = $stats->latestWeight();

        // Chart: daily weight, 7-day average, and the planned weekly change across the program.
        $chartStart = $weights->first() ? min($weights->first()['date'], $program->start()->toDateString()) : $program->start()->subDays(14)->toDateString();
        $target = [];
        if ($status['has_program'] && $stats->targetWeightOn($today) !== null) {
            for ($d = CarbonImmutable::parse($chartStart); $d->lte($program->endDate()); $d = $d->addDays(7)) {
                $target[] = ['x' => $program->dayNumber($d), 'y' => $stats->targetWeightOn($d)];
            }
        }
        $values = $weights->pluck('weight')->merge(collect($target)->pluck('y'))->filter();

        return view('livewire.dashboard', [
            'athlete' => $athlete,
            'status' => $status,
            'today' => $today,
            'phases' => Phase::orderBy('start_day')->get(),
            'workout' => $program->workoutFor($today),
            'tomorrow' => $program->workoutFor($today->addDay()),
            'active' => WorkoutSession::active(),
            'doneToday' => WorkoutSession::whereDate('date', $today->toDateString())->where('status', 'completed')->latest()->first(),
            'latest' => $latest,
            'targetWeight' => $stats->targetWeightOn($today),
            'weeklyRate' => $athlete->weeklyRate(),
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
            'hasTest' => $tests->hasProtocol(),
            'testDone' => StrengthTest::where('status', 'completed')->exists(),
            'nextScan' => $this->nextScan($status, $program),
            'chart' => [
                'weights' => $weights->map(fn ($w) => ['x' => $program->dayNumber($w['date']), 'y' => $w['weight']])->values(),
                'avg' => $weights->map(fn ($w) => ['x' => $program->dayNumber($w['date']), 'y' => $w['avg7']])->values(),
                'start' => $program->start()->toDateString(),
                'target' => $target,
                'min' => $values->isNotEmpty() ? floor($values->min() - 1) : null,
                'max' => $values->isNotEmpty() ? ceil($values->max() + 1) : null,
            ],
            'scanCount' => BodyScan::count(),
        ]);
    }

    /**
     * The program's scan days are its midpoint and its last day.
     *
     * @return array{day: int, date: CarbonImmutable}|null
     */
    private function nextScan(array $status, ProgramService $program): ?array
    {
        if (! $status['has_program'] || $status['finished']) {
            return null;
        }
        $mid = (int) round($status['total'] / 2);
        $day = $status['day'] < $mid ? $mid : $status['total'];

        return ['day' => $day, 'date' => $program->dateForDay($day)];
    }
}
