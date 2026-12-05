<?php

namespace App\Livewire;

use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Services\ProgressionService;
use App\Services\StrengthTestService;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Daily workout')]
class Today extends Component
{
    public ?string $date = null;

    public function mount(?string $date = null): void
    {
        $this->date = $date ? CarbonImmutable::parse($date)->toDateString() : app(ProgramService::class)->today()->toDateString();
    }

    public function render(ProgramService $program, ProgressionService $progression, StrengthTestService $tests)
    {
        $d = CarbonImmutable::parse($this->date);
        $workout = $program->workoutFor($d);
        $isToday = $d->isSameDay($program->today());
        $deload = (bool) $workout?->phase?->is_deload;
        $rows = [];
        foreach ($workout?->exercises ?? [] as $pe) {
            $rows[] = [
                'pe' => $pe,
                'last' => $progression->lastPerformance($pe->exercise_id),
                'suggest' => $progression->suggest($pe->exercise, $pe->rep_min, $pe->rep_max, $pe->target_rir, $pe->target_weight, null, $deload),
            ];
        }

        return view('livewire.today', [
            'd' => $d,
            'isToday' => $isToday,
            'dayNumber' => $program->dayNumber($d),
            'hasProgram' => $program->hasProgram(),
            'totalDays' => $program->totalDays(),
            'hasTest' => $tests->hasProtocol(),
            'workout' => $workout,
            'rows' => $rows,
            'phase' => $workout?->phase ?? $program->phaseForDate($d),
            'sessions' => WorkoutSession::whereDate('date', $d->toDateString())->where('status', '!=', 'abandoned')->get(),
            'active' => WorkoutSession::active(),
        ]);
    }
}
