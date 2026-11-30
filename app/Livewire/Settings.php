<?php

namespace App\Livewire;

use App\Services\AiAnalyst;
use App\Services\ProgramService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Settings')]
class Settings extends Component
{
    public string $current = '';

    public string $password = '';

    public function changePassword(): void
    {
        $this->validate(['current' => 'required', 'password' => 'required|min:10']);
        $user = Auth::user();
        if (! Hash::check($this->current, $user->password)) {
            $this->addError('current', 'Current password is wrong.');

            return;
        }
        $user->update(['password' => Hash::make($this->password)]);
        $this->reset('current', 'password');
        $this->dispatch('toast', message: 'Password changed');
    }

    public function regenerate(ProgramService $program): void
    {
        $from = max(1, $program->dayNumber($program->today()));
        $n = $program->generate($from);
        $this->dispatch('toast', message: "Rebuilt {$n} upcoming days from the template (Claude's custom days kept)");
    }

    public function render(AiAnalyst $ai)
    {
        $token = (string) config('pt.mcp_token');

        return view('livewire.settings', [
            'mcpUrl' => url('/mcp'),
            'secretUrl' => $token ? url('/mcp/'.$token) : null,
            'token' => $token,
            'aiEnabled' => $ai->enabled(),
            'model' => config('pt.anthropic.model'),
        ]);
    }
}
