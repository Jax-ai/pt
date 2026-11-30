<?php

namespace App\Livewire;

use App\Models\WorkoutSession;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

#[Title('Workout history')]
class History extends Component
{
    use WithPagination;

    public function render()
    {
        return view('livewire.history', ['sessions' => WorkoutSession::with('gym')->where('status', 'completed')->orderByDesc('date')->orderByDesc('id')->paginate(20)]);
    }
}
