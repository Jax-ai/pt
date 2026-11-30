<?php

namespace App\Livewire;

use App\Models\WorkoutSession;
use Livewire\Attributes\Url;
use Livewire\Component;

class SessionDetail extends Component
{
    public WorkoutSession $session;

    #[Url]
    public bool $finished = false;

    public function delete()
    {
        $this->session->delete();

        return $this->redirectRoute('history', navigate: true);
    }

    public function render()
    {
        $this->session->load(['exercises.exercise', 'exercises.sets', 'exercises.replacedExercise', 'gym']);

        return view('livewire.session-detail', ['s' => $this->session])->title($this->session->title);
    }
}
