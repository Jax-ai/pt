<?php

namespace App\Livewire;

use App\Models\Exercise;
use App\Models\SessionExercise;
use App\Services\ProgressionService;
use Livewire\Component;

class ExerciseShow extends Component
{
    public string $slug;

    public function mount(string $slug): void
    {
        $this->slug = $slug;
    }

    public function render(ProgressionService $progression)
    {
        $ex = Exercise::where('slug', $this->slug)->firstOrFail();
        $history = $progression->e1rmHistory($ex->id);
        $recent = SessionExercise::where('exercise_id', $ex->id)->whereHas('sets')->with(['sets', 'session'])
            ->orderByDesc('id')->limit(10)->get();

        return view('livewire.exercise-show', [
            'ex' => $ex, 'history' => $history, 'recent' => $recent,
            'alternatives' => $ex->alternativeModels(), 'testE1rm' => $progression->testE1rm($ex),
        ])->title($ex->name);
    }
}
