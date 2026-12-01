<?php

namespace App\Http\Controllers;

use App\Services\Strava\StravaException;
use App\Services\Strava\StravaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Strava OAuth: send the athlete to Strava's consent page and take the authorization code back.
 */
class StravaController extends Controller
{
    public function connect(Request $request, StravaService $strava): RedirectResponse
    {
        if (! $strava->isConfigured()) {
            return $this->back('error', 'Strava isn\'t set up yet: add STRAVA_CLIENT_ID and STRAVA_CLIENT_SECRET to the server .env.');
        }
        $state = Str::random(40);
        $request->session()->put('strava_oauth_state', $state);

        return redirect()->away($strava->authorizationUrl($state));
    }

    public function callback(Request $request, StravaService $strava): RedirectResponse
    {
        $expected = $request->session()->pull('strava_oauth_state');
        if (! is_string($expected) || ! hash_equals($expected, (string) $request->query('state'))) {
            return $this->back('error', 'That Strava sign-in link expired. Try connecting again.');
        }
        if ($request->query('error') || ! $request->query('code')) {
            return $this->back('error', 'Strava connection cancelled.');
        }

        try {
            $account = $strava->connect($request->user(), (string) $request->query('code'), $request->query('scope'));
        } catch (StravaException $e) {
            report($e);

            return $this->back('error', 'Strava didn\'t accept the sign-in. Try again in a moment.');
        }

        if (! $account->canPost()) {
            return $this->back('warning', 'Connected as '.$account->displayName().', but without permission to upload. Reconnect and keep "Upload your activities" ticked.');
        }

        return $this->back('success', 'Connected to Strava as '.$account->displayName().'.');
    }

    private function back(string $level, string $message): RedirectResponse
    {
        return redirect()->route('settings')->with('strava', ['level' => $level, 'message' => $message]);
    }
}
