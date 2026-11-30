<?php

namespace App\Livewire;

use App\Models\Exercise;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Exercise library')]
class ExerciseLibrary extends Component
{
    #[Url]
    public string $q = '';

    #[Url]
    public string $muscle = '';

    #[Url]
    public bool $program = false;

    public function render()
    {
        $inProgram = \App\Models\TemplateExercise::pluck('exercise_id')->unique();
        $all = Exercise::orderBy('name')->get();
        $muscles = $all->flatMap(fn ($e) => $e->primary_muscles ?? [])->unique()->sort()->values();
        $list = $all
            ->when($this->q !== '', fn ($c) => $c->filter(fn ($e) => str_contains(mb_strtolower($e->name.' '.implode(' ', $e->primary_muscles ?? []).' '.implode(' ', $e->equipment ?? [])), mb_strtolower($this->q))))
            ->when($this->muscle !== '', fn ($c) => $c->filter(fn ($e) => in_array($this->muscle, $e->primary_muscles ?? [], true)))
            ->when($this->program, fn ($c) => $c->filter(fn ($e) => $inProgram->contains($e->id)));

        return view('livewire.exercise-library', ['list' => $list->values(), 'muscles' => $muscles, 'inProgram' => $inProgram, 'total' => $all->count()]);
    }
}
