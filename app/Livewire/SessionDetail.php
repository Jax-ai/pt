<?php

namespace App\Livewire;

use App\Models\StravaAccount;
use App\Models\WorkoutSession;
use App\Services\Strava\StravaException;
use App\Services\Strava\StravaService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Url;
use Livewire\Component;

class SessionDetail extends Component
{
    public WorkoutSession $session;

    #[Url]
    public bool $finished = false;

    public string $stravaName = '';

    public string $stravaDescription = '';

    public string $stravaVisibility = '';

    public function mount(StravaService $strava): void
    {
        $account = $this->stravaAccount();
        if ($account && $this->session->status === 'completed') {
            $built = $strava->preview($this->session);
            $this->stravaName = $built['name'];
            $this->stravaDescription = $built['description'];
            $this->stravaVisibility = (string) $account->default_visibility;
        }
    }

    public function postToStrava(StravaService $strava): void
    {
        $this->validate([
            'stravaName' => 'required|string|max:250',
            'stravaDescription' => 'nullable|string|max:5000',
            'stravaVisibility' => ['nullable', Rule::in(array_keys(StravaAccount::VISIBILITIES))],
        ]);
        $account = $this->stravaAccount();
        if (! $account) {
            $this->dispatch('toast', message: 'Connect Strava in Settings first');

            return;
        }

        try {
            $strava->post($this->session, $account, [
                'name' => $this->stravaName, 'description' => $this->stravaDescription, 'visibility' => $this->stravaVisibility,
            ]);
            $this->dispatch('toast', message: $this->session->strava_status === 'posted' ? 'Posted to Strava' : 'Sent to Strava');
        } catch (StravaException $e) {
            report($e);
            $this->dispatch('toast', message: $e->getMessage());
        }
    }

    /** Polled while Strava processes the upload. */
    public function checkStrava(StravaService $strava): void
    {
        $account = $this->stravaAccount();
        if (! $account || $this->session->strava_status !== 'processing') {
            return;
        }

        try {
            $strava->checkUpload($this->session, $account);
        } catch (StravaException $e) {
            report($e);
        }
        if ($this->session->strava_status === 'posted') {
            $this->dispatch('toast', message: 'Your workout is on Strava');
        }
    }

    public function delete()
    {
        $this->session->delete();

        return $this->redirectRoute('history', navigate: true);
    }

    public function render(StravaService $strava)
    {
        $this->session->load(['exercises.exercise', 'exercises.sets', 'exercises.replacedExercise', 'gym']);
        $account = $this->stravaAccount();

        return view('livewire.session-detail', [
            's' => $this->session,
            'strava' => $account,
            'stravaPreview' => $account && $this->session->status === 'completed' ? $strava->preview($this->session) : null,
            // Strava usually finishes in seconds; stop polling after a few minutes.
            'stravaPolling' => $this->session->strava_status === 'processing' && $this->session->updated_at->gt(now()->subMinutes(3)),
        ])->title($this->session->title);
    }

    private function stravaAccount(): ?StravaAccount
    {
        return Auth::user()->stravaAccount()->first();
    }
}
