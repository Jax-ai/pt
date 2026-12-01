<?php

namespace App\Services\Strava;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Psr\Http\Message\ResponseInterface;

/**
 * Thin, stateless client for the Strava API v3 (developers.strava.com/docs/reference).
 *
 * Token-bearing methods take the access token as their first argument; StravaService owns refreshing it.
 * Every response's rate-limit headers are cached under "strava.rate_limit" so the app can show usage.
 */
class StravaClient
{
    public function __construct(
        private readonly ?string $clientId,
        private readonly ?string $clientSecret,
        private readonly string $apiUrl,
        private readonly string $oauthUrl,
    ) {}

    public static function fromConfig(): self
    {
        return new self(
            config('services.strava.client_id'),
            config('services.strava.client_secret'),
            rtrim((string) config('services.strava.api_url'), '/'),
            rtrim((string) config('services.strava.oauth_url'), '/'),
        );
    }

    public function isConfigured(): bool
    {
        return filled($this->clientId) && filled($this->clientSecret);
    }

    // ── OAuth ────────────────────────────────────────────────────────────────

    /**
     * The Strava consent page. On mobile the same URL opens the Strava app when installed.
     *
     * @param  list<string>  $scopes
     */
    public function authorizationUrl(string $redirectUri, string $state, array $scopes, bool $forcePrompt = false): string
    {
        return $this->oauthUrl.'/authorize?'.http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $redirectUri,
            'response_type' => 'code',
            'approval_prompt' => $forcePrompt ? 'force' : 'auto',
            'scope' => implode(',', $scopes),
            'state' => $state,
        ]);
    }

    /**
     * Exchange the one-time authorization code for tokens.
     *
     * @return array{token_type: string, expires_at: int, expires_in: int, refresh_token: string, access_token: string, athlete: array<string, mixed>, scope?: string}
     */
    public function exchangeCode(string $code): array
    {
        return $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code], 'sign-in');
    }

    /**
     * Strava rotates refresh tokens: always store the refresh_token from the response – the old one stops working.
     *
     * @return array{token_type: string, expires_at: int, expires_in: int, refresh_token: string, access_token: string}
     */
    public function refreshToken(string $refreshToken): array
    {
        return $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken], 'token refresh');
    }

    /**
     * Revoke a token (POST /oauth/revoke, Strava's deauthorization endpoint from June 2026). Revoking a refresh token also
     * revokes its access tokens, which removes the app from the athlete's Strava settings. Returns 200 even for unknown tokens.
     */
    public function revoke(string $token, ?string $tokenTypeHint = 'refresh_token'): void
    {
        $response = Http::asForm()->acceptJson()->timeout(15)
            ->withBasicAuth((string) $this->clientId, (string) $this->clientSecret)
            ->post($this->oauthUrl.'/revoke', array_filter(['token' => $token, 'token_type_hint' => $tokenTypeHint]));
        $this->throwUnlessOk($response, 'disconnect');
    }

    // ── Athlete ──────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    public function getAthlete(string $accessToken): array
    {
        return $this->get($accessToken, '/athlete', [], 'athlete lookup');
    }

    /** Totals from activities visible to Everyone. The id must be the authenticated athlete's. @return array<string, mixed> */
    public function getAthleteStats(string $accessToken, int|string $athleteId): array
    {
        return $this->get($accessToken, '/athletes/'.$athleteId.'/stats', [], 'athlete stats');
    }

    /** Heart-rate and power zones (needs profile:read_all). @return array<string, mixed> */
    public function getAthleteZones(string $accessToken): array
    {
        return $this->get($accessToken, '/athlete/zones', [], 'athlete zones');
    }

    // ── Activities ───────────────────────────────────────────────────────────

    /** @return list<array<string, mixed>> */
    public function listActivities(string $accessToken, ?int $before = null, ?int $after = null, int $page = 1, int $perPage = 30): array
    {
        return $this->get($accessToken, '/athlete/activities', array_filter([
            'before' => $before, 'after' => $after, 'page' => $page, 'per_page' => min(200, $perPage),
        ]), 'activity list');
    }

    /** @return array<string, mixed> */
    public function getActivity(string $accessToken, int|string $activityId, bool $includeAllEfforts = false): array
    {
        return $this->get($accessToken, '/activities/'.$activityId, $includeAllEfforts ? ['include_all_efforts' => 'true'] : [], 'activity lookup');
    }

    /**
     * Create a manual activity (no sets, no muscle map). Required: name, sport_type, start_date_local, elapsed_time.
     * Optional: description, distance, trainer, commute, visibility (followers_only | only_me).
     *
     * @param  array<string, mixed>  $activity
     * @return array<string, mixed>
     */
    public function createActivity(string $accessToken, array $activity): array
    {
        $response = $this->api($accessToken)->asForm()->post('/activities', $activity);
        $this->throwUnlessOk($response, 'activity create');

        return $response->json();
    }

    /**
     * Update name, description, sport_type, trainer, commute, hide_from_home, gear_id or visibility.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public function updateActivity(string $accessToken, int|string $activityId, array $changes): array
    {
        $response = $this->api($accessToken)->asJson()->put('/activities/'.$activityId, $changes);
        $this->throwUnlessOk($response, 'activity update');

        return $response->json();
    }

    // ── Uploads ──────────────────────────────────────────────────────────────

    /**
     * Upload an activity file (fit, tcx, gpx, their .gz forms, or json for strength workouts). Processing is asynchronous:
     * poll getUpload() until activity_id is set or error is not null.
     *
     * @param  array{name?: string, description?: string, sport_type?: string, trainer?: int, commute?: int, external_id?: string, visibility?: string}  $params
     * @return array{id: int, id_str?: string, external_id: ?string, error: ?string, status: string, activity_id: ?int}
     */
    public function upload(string $accessToken, string $contents, string $filename, string $dataType, array $params = []): array
    {
        $response = $this->api($accessToken)->timeout(60)
            ->attach('file', $contents, $filename)
            ->post('/uploads', array_filter(['data_type' => $dataType] + $params, fn ($v) => $v !== null && $v !== ''));
        $this->throwUnlessOk($response, 'upload');

        return $response->json();
    }

    /** Strava suggests polling no more than once a second. @return array{id: int, id_str?: string, external_id: ?string, error: ?string, status: string, activity_id: ?int} */
    public function getUpload(string $accessToken, int|string $uploadId): array
    {
        return $this->get($accessToken, '/uploads/'.$uploadId, [], 'upload status');
    }

    // ── Webhook subscription (one per app, app credentials only) ──────────

    /** Strava immediately sends a GET to $callbackUrl with hub.challenge, which must be echoed within 2 seconds. @return array{id: int} */
    public function createPushSubscription(string $callbackUrl, string $verifyToken): array
    {
        $response = Http::asForm()->acceptJson()->timeout(20)->post($this->apiUrl.'/push_subscriptions', [
            'client_id' => $this->clientId, 'client_secret' => $this->clientSecret,
            'callback_url' => $callbackUrl, 'verify_token' => $verifyToken,
        ]);
        $this->throwUnlessOk($response, 'webhook subscription');

        return $response->json();
    }

    /** @return list<array{id: int, callback_url: string, created_at: string, updated_at: string}> */
    public function viewPushSubscriptions(): array
    {
        $response = Http::acceptJson()->timeout(15)->get($this->apiUrl.'/push_subscriptions', [
            'client_id' => $this->clientId, 'client_secret' => $this->clientSecret,
        ]);
        $this->throwUnlessOk($response, 'webhook lookup');

        return $response->json() ?? [];
    }

    public function deletePushSubscription(int|string $subscriptionId): void
    {
        $response = Http::acceptJson()->timeout(15)->delete($this->apiUrl.'/push_subscriptions/'.$subscriptionId.'?'.http_build_query([
            'client_id' => $this->clientId, 'client_secret' => $this->clientSecret,
        ]));
        $this->throwUnlessOk($response, 'webhook removal');
    }

    // ── Rate limits ──────────────────────────────────────────────────────────

    /**
     * Last seen usage: Strava sends "15-minute,daily" pairs. Windows reset on the quarter hour and at midnight UTC.
     *
     * @return array{limit: array{int, int}, usage: array{int, int}, read_limit: ?array{int, int}, read_usage: ?array{int, int}, at: string}|null
     */
    public function rateLimit(): ?array
    {
        return Cache::get('strava.rate_limit');
    }

    // ── Internals ────────────────────────────────────────────────────────────

    private function api(string $accessToken): PendingRequest
    {
        return Http::baseUrl($this->apiUrl)->withToken($accessToken)->acceptJson()->timeout(20)
            ->withResponseMiddleware(function (ResponseInterface $response) {
                $this->recordRateLimit($response);

                return $response;
            });
    }

    /** @param  array<string, mixed>  $query */
    private function get(string $accessToken, string $path, array $query, string $action): array
    {
        $response = $this->api($accessToken)->get($path, $query);
        $this->throwUnlessOk($response, $action);

        return $response->json() ?? [];
    }

    /** @param  array<string, string>  $params */
    private function tokenRequest(array $params, string $action): array
    {
        $response = Http::asForm()->acceptJson()->timeout(15)->post($this->oauthUrl.'/token', [
            'client_id' => $this->clientId, 'client_secret' => $this->clientSecret,
        ] + $params);
        $this->throwUnlessOk($response, $action);

        return $response->json();
    }

    private function throwUnlessOk(Response $response, string $action): void
    {
        if (! $response->successful()) {
            throw StravaException::fromResponse($response, $action);
        }
    }

    private function recordRateLimit(ResponseInterface $response): void
    {
        $pair = function (?string $header): ?array {
            if (! $header || ! str_contains($header, ',')) {
                return null;
            }

            return array_map('intval', array_slice(explode(',', $header), 0, 2));
        };
        $limit = $pair($response->getHeaderLine('X-RateLimit-Limit'));
        $usage = $pair($response->getHeaderLine('X-RateLimit-Usage'));
        if ($limit && $usage) {
            Cache::put('strava.rate_limit', [
                'limit' => $limit, 'usage' => $usage,
                'read_limit' => $pair($response->getHeaderLine('X-ReadRateLimit-Limit')),
                'read_usage' => $pair($response->getHeaderLine('X-ReadRateLimit-Usage')),
                'at' => now()->toIso8601String(),
            ], now()->addDay());
        }
    }
}
