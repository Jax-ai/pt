<?php

namespace App\Livewire;

use App\Models\StravaAccount;
use App\Services\AiAnalyst;
use App\Services\ProgramService;
use App\Services\Strava\StravaService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Settings')]
class Settings extends Component
{
    public string $current = '';

    public string $password = '';

    public bool $stravaAutoPost = false;

    public string $stravaVisibility = '';

    public function mount(): void
    {
        $account = Auth::user()->stravaAccount;
        $this->stravaAutoPost = (bool) $account?->auto_post;
        $this->stravaVisibility = (string) $account?->default_visibility;
    }

    public function updatedStravaAutoPost(bool $value): void
    {
        Auth::user()->stravaAccount?->update(['auto_post' => $value]);
        $this->dispatch('toast', message: $value ? 'Workouts post to Strava when you finish' : 'Auto-post off – post from the workout summary');
    }

    public function updatedStravaVisibility(string $value): void
    {
        $this->validate(['stravaVisibility' => ['nullable', Rule::in(array_keys(StravaAccount::VISIBILITIES))]]);
        Auth::user()->stravaAccount?->update(['default_visibility' => $value ?: null]);
        $this->dispatch('toast', message: 'Strava visibility: '.StravaAccount::VISIBILITIES[$value]);
    }

    public function disconnectStrava(StravaService $strava): void
    {
        $account = Auth::user()->stravaAccount;
        if ($account) {
            $strava->disconnect($account);
        }
        $this->reset('stravaAutoPost', 'stravaVisibility');
        $this->dispatch('toast', message: 'Strava disconnected');
    }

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

    public function render(AiAnalyst $ai, StravaService $strava)
    {
        $token = (string) config('pt.mcp_token');

        return view('livewire.settings', [
            'strava' => Auth::user()->stravaAccount()->first(),
            'stravaConfigured' => $strava->isConfigured(),
            'stravaNotice' => session('strava'),
            'stravaCallbackDomain' => parse_url(url('/'), PHP_URL_HOST),
            'mcpUrl' => url('/mcp'),
            'secretUrl' => $token ? url('/mcp/'.$token) : null,
            'token' => $token,
            'aiEnabled' => $ai->enabled(),
            'model' => config('pt.anthropic.model'),
        ]);
    }
}
