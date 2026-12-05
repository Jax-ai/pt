<?php

namespace App\Livewire;

use App\Models\Phase;
use App\Models\PlannedWorkout;
use App\Models\WorkoutSession;
use App\Services\ProgramService;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Program')]
class Program extends Component
{
    public function render(ProgramService $program)
    {
        $workouts = PlannedWorkout::with('phase')->orderBy('date')->get()->keyBy(fn ($w) => $w->date->toDateString());
        $done = WorkoutSession::where('status', 'completed')->get()->keyBy(fn ($s) => $s->date->toDateString());

        return view('livewire.program', [
            'hasProgram' => $program->hasProgram(),
            'phases' => Phase::orderBy('start_day')->get(),
            'workouts' => $workouts,
            'done' => $done,
            'start' => $program->start(),
            'end' => $program->endDate(),
            'totalDays' => $program->totalDays(),
            'today' => $program->today()->toDateString(),
        ])->title($program->hasProgram() ? $program->totalDays().'-day program' : 'Program');
    }
}
