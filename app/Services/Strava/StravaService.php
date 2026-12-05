<?php

namespace App\Services\Strava;

use App\Models\StravaAccount;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Support\CurrentAthlete;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * App-level Strava integration: connecting an athlete, keeping tokens fresh, posting workouts and handling webhook events.
 */
class StravaService
{
    public const SPORT_TYPE = 'WeightTraining';

    public function __construct(
        private readonly StravaClient $client,
        private readonly StravaWorkoutBuilder $builder,
    ) {}

    public function isConfigured(): bool
    {
        return $this->client->isConfigured();
    }

    public function authorizationUrl(string $state): string
    {
        return $this->client->authorizationUrl(route('strava.callback'), $state, config('services.strava.scopes'));
    }

    /**
     * Finish the OAuth flow. The athlete can untick scopes on Strava's consent page, so the granted scope string
     * (from the redirect, or the token response) decides what the app may do.
     */
    public function connect(User $user, string $code, ?string $grantedScope = null): StravaAccount
    {
        $tokens = $this->client->exchangeCode($code);
        $athlete = $tokens['athlete'] ?? [];
        $scopes = array_values(array_filter(preg_split('/[\s,]+/', (string) ($grantedScope ?: ($tokens['scope'] ?? '')))));

        // One Strava athlete links to one app user.
        StravaAccount::where('athlete_id', $athlete['id'] ?? 0)->where('user_id', '!=', $user->id)->delete();

        return StravaAccount::updateOrCreate(['user_id' => $user->id], [
            'athlete_id' => $athlete['id'],
            'firstname' => $athlete['firstname'] ?? null,
            'lastname' => $athlete['lastname'] ?? null,
            'username' => $athlete['username'] ?? null,
            'profile_url' => $this->profileUrl($athlete),
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_at' => now()->setTimestamp((int) $tokens['expires_at']),
            'scopes' => $scopes,
        ]);
    }

    /**
     * A valid access token, refreshed when it is within five minutes of expiry. Strava rotates the refresh token and
     * invalidates the old one at once, so refreshes are serialised with a lock and the new pair is saved immediately.
     */
    public function accessToken(StravaAccount $account): string
    {
        if (! $account->tokenNeedsRefresh()) {
            return $account->access_token;
        }

        return Cache::lock('strava-token-'.$account->id, 20)->block(15, function () use ($account) {
            $account->refresh();
            if ($account->tokenNeedsRefresh()) {
                $tokens = $this->client->refreshToken($account->refresh_token);
                $account->update([
                    'access_token' => $tokens['access_token'],
                    'refresh_token' => $tokens['refresh_token'],
                    'expires_at' => now()->setTimestamp((int) $tokens['expires_at']),
                ]);
            }

            return $account->access_token;
        });
    }

    /** Revoke on Strava (removes the app from the athlete's settings) and forget the tokens locally either way. */
    public function disconnect(StravaAccount $account): void
    {
        try {
            $this->client->revoke($account->refresh_token, 'refresh_token');
        } catch (StravaException $e) {
            report($e);
        } finally {
            $account->delete();
        }
    }

    /** @return array<string, mixed> */
    public function athlete(StravaAccount $account): array
    {
        return $this->client->getAthlete($this->accessToken($account));
    }

    /** @return array<string, mixed> */
    public function preview(WorkoutSession $session): array
    {
        return $this->builder->build($session);
    }

    /**
     * Post a finished workout. With logged sets it goes up as a strength JSON file, so Strava shows the exercises, sets
     * and muscle map; a workout without sets becomes a manual WeightTraining activity. Strava processes uploads
     * asynchronously: the session is left "processing" and checkUpload() finishes the job.
     *
     * @param  array{name?: ?string, description?: ?string, visibility?: ?string}  $options
     *
     * @throws StravaException
     */
    public function post(WorkoutSession $session, StravaAccount $account, array $options = []): WorkoutSession
    {
        if (! $account->canPost()) {
            throw new StravaException('Strava did not grant upload access. Reconnect Strava and keep "Upload your activities" ticked.', 403);
        }
        if (! $session->canPostToStrava()) {
            return $session;
        }

        $built = $this->builder->build($session);
        $name = Str::limit(trim((string) ($options['name'] ?? '')) ?: $built['name'], 250, '');
        $description = trim((string) ($options['description'] ?? '')) ?: $built['description'];
        $visibility = $this->visibility($options['visibility'] ?? $account->default_visibility);

        try {
            $token = $this->accessToken($account);
            if ($built['set_count'] === 0) {
                $activity = $this->client->createActivity($token, array_filter([
                    'name' => $name,
                    'sport_type' => self::SPORT_TYPE,
                    'start_date_local' => $session->started_at?->copy()->setTimezone(config('pt.timezone'))->format('Y-m-d\TH:i:s\Z')
                        ?? $built['document']['start_time'],
                    'elapsed_time' => $built['elapsed_seconds'],
                    'description' => $description,
                    'visibility' => $visibility,
                ]));
                $session->update([
                    'strava_status' => 'posted', 'strava_upload_id' => null, 'strava_error' => null,
                    'strava_activity_id' => (string) ($activity['id_str'] ?? $activity['id']), 'strava_posted_at' => now(),
                ]);

                return $session;
            }

            $upload = $this->client->upload(
                $token,
                json_encode($built['document'], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'pt-workout-'.$session->id.'.json',
                'json',
                [
                    'name' => $name,
                    'description' => $description,
                    'sport_type' => self::SPORT_TYPE,
                    'external_id' => 'pt-workout-'.$session->id.'-'.now()->timestamp,
                    'visibility' => $visibility,
                ],
            );
        } catch (StravaException $e) {
            $session->update(['strava_status' => 'failed', 'strava_error' => $e->getMessage()]);

            throw $e;
        }

        $session->update([
            'strava_status' => 'processing',
            'strava_upload_id' => (string) ($upload['id_str'] ?? $upload['id']),
            'strava_activity_id' => null,
            'strava_error' => null,
            'strava_posted_at' => null,
        ]);

        return $this->applyUploadStatus($session, $upload);
    }

    /** Poll Strava for an upload in progress (Strava asks for no more than one poll a second). */
    public function checkUpload(WorkoutSession $session, StravaAccount $account): WorkoutSession
    {
        if ($session->strava_status !== 'processing' || ! $session->strava_upload_id) {
            return $session;
        }

        return $this->applyUploadStatus($session, $this->client->getUpload($this->accessToken($account), $session->strava_upload_id));
    }

    /**
     * Webhook events carry no signature, so each one is confirmed with Strava before anything changes.
     *
     * @param  array{object_type?: string, object_id?: int|string, aspect_type?: string, owner_id?: int|string, updates?: array<string, mixed>, upload_id?: int|string}  $event
     */
    public function handleWebhookEvent(array $event): void
    {
        $account = StravaAccount::with('user')->where('athlete_id', $event['owner_id'] ?? 0)->first();
        if (! $account?->user) {
            return;
        }

        // Webhooks arrive without a signed-in user: work as the athlete who owns this Strava account.
        app(CurrentAthlete::class)->as($account->user, fn () => $this->handleAccountEvent($account, $event));
    }

    /** @param  array<string, mixed>  $event */
    private function handleAccountEvent(StravaAccount $account, array $event): void
    {
        $type = $event['object_type'] ?? null;
        $aspect = $event['aspect_type'] ?? null;
        $objectId = (string) ($event['object_id'] ?? '');

        try {
            if ($type === 'athlete' && ($event['updates']['authorized'] ?? null) === 'false') {
                $this->confirmDeauthorized($account);

                return;
            }
            if ($type !== 'activity' || $objectId === '') {
                return;
            }
            if ($aspect === 'delete') {
                $this->confirmDeleted($account, $objectId);
            } elseif ($aspect === 'create' && ! empty($event['upload_id'])) {
                $session = WorkoutSession::where('strava_status', 'processing')->where('strava_upload_id', (string) $event['upload_id'])->first();
                if ($session) {
                    $this->checkUpload($session, $account);
                }
            }
        } catch (StravaException $e) {
            report($e);
        }
    }

    /** @param  array{id?: int, id_str?: string, error?: ?string, status?: string, activity_id?: int|string|null}  $upload */
    private function applyUploadStatus(WorkoutSession $session, array $upload): WorkoutSession
    {
        if (! empty($upload['error'])) {
            $session->update(['strava_status' => 'failed', 'strava_error' => $this->cleanError((string) $upload['error'])]);
        } elseif (! empty($upload['activity_id'])) {
            $session->update([
                'strava_status' => 'posted', 'strava_activity_id' => (string) $upload['activity_id'],
                'strava_error' => null, 'strava_posted_at' => now(),
            ]);
        }

        return $session;
    }

    private function confirmDeauthorized(StravaAccount $account): void
    {
        try {
            $this->athlete($account);
        } catch (StravaException $e) {
            if ($e->isUnauthorized() || $e->status === 400) {
                $account->delete();

                return;
            }
            throw $e;
        }
    }

    private function confirmDeleted(StravaAccount $account, string $activityId): void
    {
        $sessions = WorkoutSession::where('strava_activity_id', $activityId)->get();
        if ($sessions->isEmpty()) {
            return;
        }
        try {
            $this->client->getActivity($this->accessToken($account), $activityId);
        } catch (StravaException $e) {
            if (! $e->isNotFound()) {
                throw $e;
            }
            $sessions->each->update([
                'strava_status' => null, 'strava_activity_id' => null, 'strava_upload_id' => null,
                'strava_posted_at' => null, 'strava_error' => 'Deleted on Strava',
            ]);
        }
    }

    /** Strava only accepts the restrictive settings; anything else means "use the athlete's default". */
    private function visibility(?string $visibility): ?string
    {
        return in_array($visibility, ['followers_only', 'only_me'], true) ? $visibility : null;
    }

    private function cleanError(string $error): string
    {
        return Str::limit(trim(html_entity_decode(strip_tags($error))), 500);
    }

    /** @param  array<string, mixed>  $athlete */
    private function profileUrl(array $athlete): ?string
    {
        $url = $athlete['profile_medium'] ?? $athlete['profile'] ?? null;

        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }
}
