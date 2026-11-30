<?php

namespace App\Livewire;

use App\Models\DailyLog;
use App\Models\Measurement;
use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Services\ProgressionService;
use App\Services\StatsService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Progress')]
class Stats extends Component
{
    public ?int $exerciseId = null;

    public function render(StatsService $stats, ProgramService $program, ProgressionService $progression)
    {
        $board = $stats->strengthBoard();
        $this->exerciseId ??= $board->first()['exercise']->id ?? null;
        $weights = $stats->weightSeries();
        $sessions = WorkoutSession::where('status', 'completed')->orderBy('date')->get();
        $weeklyVolume = $sessions->groupBy(fn ($s) => max(0, intdiv((int) $program->start()->diffInDays($s->date, false), 7) + 1))
            ->map(fn ($g, $w) => ['week' => 'W'.$w, 'volume' => $g->sum(fn ($s) => $s->summary['volume_kg'] ?? 0), 'sets' => $g->sum(fn ($s) => $s->summary['sets'] ?? 0)])->values();
        $daily = DailyLog::orderByDesc('date')->limit(14)->get();

        return view('livewire.stats', [
            'weights' => $weights,
            'weekly' => $stats->weeklyWeights(),
            'advice' => $stats->calorieAdvice(),
            'board' => $board,
            'history' => $this->exerciseId ? $progression->e1rmHistory($this->exerciseId) : collect(),
            'weeklyVolume' => $weeklyVolume,
            'muscles' => $stats->setsPerMuscle(7),
            'muscles28' => $stats->setsPerMuscle(28),
            'adherence' => $stats->adherence(),
            'measurements' => Measurement::orderBy('date')->get(),
            'daily' => $daily,
            'scan' => $stats->scanProgress(),
        ]);
    }
}
