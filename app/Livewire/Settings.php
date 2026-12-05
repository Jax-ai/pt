<?php

namespace App\Livewire;

use App\Models\StravaAccount;
use App\Services\AiAnalyst;
use App\Services\ProgramService;
use App\Services\Strava\StravaService;
use App\Support\AthleteProfile;
use App\Support\Goal;
use App\Support\Joints;
use App\Support\Limitations;
use App\Support\Sex;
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

    /** @var array<string, mixed> */
    public array $profile = [];

    /** @var list<array<string, mixed>> */
    public array $limitations = [];

    public function mount(): void
    {
        $user = Auth::user();
        $this->profile = [
            'name' => $user->name, 'sex' => $user->sex, 'birth_date' => $user->birth_date?->toDateString(), 'height_cm' => $user->height_cm,
            'goal' => $user->goalEnum()->value, 'weekly_rate' => $user->weekly_rate, 'start_weight' => $user->start_weight,
            'target_weight_min' => $user->target_weight_min, 'target_weight_max' => $user->target_weight_max,
        ];
        $this->limitations = array_map(fn (array $l) => [
            'joint' => $l['joint'], 'side' => $l['side'] ?? 'both', 'pain_limit' => $l['pain_limit'], 'notes' => $l['notes'],
            'avoid' => $l['avoid'], 'caps' => $l['caps'],
        ], $user->limitationList());
        $account = $user->stravaAccount;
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

    public function saveProfile(): void
    {
        $this->validate(array_merge(AthleteProfile::rules('profile.'), [
            'profile.name' => ['required', 'string', 'max:80'],
            'profile.goal' => ['required', Rule::in(array_keys(Goal::options()))],
        ]));
        Auth::user()->update(AthleteProfile::clean($this->profile));
        $this->dispatch('toast', message: 'Profile saved');
    }

    public function addLimitation(): void
    {
        $this->limitations[] = ['joint' => 'wrist', 'side' => 'both', 'pain_limit' => Joints::DEFAULT_PAIN_LIMIT, 'notes' => null, 'avoid' => [], 'caps' => []];
    }

    public function removeLimitation(int $index): void
    {
        unset($this->limitations[$index]);
        $this->limitations = array_values($this->limitations);
    }

    public function saveLimitations(): void
    {
        $this->validate(Limitations::rules('limitations'));
        Auth::user()->update(['limitations' => Limitations::clean($this->limitations)]);
        $this->dispatch('toast', message: $this->limitations ? 'Limitations saved – flagged exercises now show a pain check' : 'Limitations cleared');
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
        if (! $program->hasProgram()) {
            return;
        }
        $from = max(1, $program->dayNumber($program->today()));
        $n = $program->generate($from);
        $this->dispatch('toast', message: "Rebuilt {$n} upcoming days from the template (Claude's custom days kept)");
    }

    public function render(AiAnalyst $ai, StravaService $strava)
    {
        $user = Auth::user();
        // The static token and secret URL act as the first account: only that account may see them.
        $token = $user->isOwner() ? (string) config('pt.mcp_token') : '';

        return view('livewire.settings', [
            'athlete' => $user,
            'goals' => Goal::cases(),
            'sexes' => Sex::options(),
            'joints' => Joints::ALL,
            'sides' => Joints::SIDES,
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
