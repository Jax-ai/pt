<?php

namespace Tests\Feature;

use App\Livewire\SessionDetail;
use App\Livewire\Settings;
use App\Livewire\Tracker;
use App\Mcp\Servers\TrainerServer;
use App\Mcp\Tools;
use App\Models\Exercise;
use App\Models\StravaAccount;
use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Services\Strava\StravaClient;
use App\Services\Strava\StravaService;
use App\Services\Strava\StravaWorkoutBuilder;
use App\Services\WorkoutService;
use App\Support\StravaExercises;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\TestWith;

class StravaTest extends PtTestCase
{
    private const API = 'https://www.strava.com/api/v3';

    private const OAUTH = 'https://www.strava.com/oauth';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'services.strava.client_id' => '4242',
            'services.strava.client_secret' => 'client-secret',
            'services.strava.webhook_verify_token' => 'verify-me',
        ]);
        Http::preventStrayRequests();
    }

    // ── Connecting ───────────────────────────────────────────────────────────

    public function test_connect_sends_the_athlete_to_strava_with_upload_scope_and_a_state(): void
    {
        $response = $this->actingAs($this->user)->get(route('strava.connect'));

        $location = $response->headers->get('Location');
        $this->assertStringStartsWith(self::OAUTH.'/authorize?', $location);
        parse_str(parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame('4242', $query['client_id']);
        $this->assertSame(route('strava.callback'), $query['redirect_uri']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('read,activity:read_all,activity:write', $query['scope']);
        $this->assertSame(session('strava_oauth_state'), $query['state']);
    }

    public function test_connect_without_app_credentials_explains_the_setup(): void
    {
        config(['services.strava.client_id' => null]);

        $this->actingAs($this->user)->get(route('strava.connect'))
            ->assertRedirect(route('settings'))
            ->assertSessionHas('strava.level', 'error');
    }

    public function test_callback_with_a_wrong_state_is_rejected_without_calling_strava(): void
    {
        $this->actingAs($this->user)->withSession(['strava_oauth_state' => 'expected'])
            ->get(route('strava.callback', ['state' => 'forged', 'code' => 'abc', 'scope' => 'read,activity:write']))
            ->assertRedirect(route('settings'))
            ->assertSessionHas('strava.level', 'error');

        $this->assertDatabaseCount('strava_accounts', 0);
    }

    public function test_callback_stores_the_athlete_with_encrypted_tokens_and_the_granted_scopes(): void
    {
        Http::fake([self::OAUTH.'/token' => Http::response($this->tokenResponse())]);

        $this->actingAs($this->user)->withSession(['strava_oauth_state' => 'state-1'])
            ->get(route('strava.callback', ['state' => 'state-1', 'code' => 'the-code', 'scope' => 'read,activity:read_all,activity:write']))
            ->assertRedirect(route('settings'))
            ->assertSessionHas('strava.level', 'success');

        Http::assertSent(fn (Request $r) => $r->url() === self::OAUTH.'/token' && $r['grant_type'] === 'authorization_code'
            && $r['code'] === 'the-code' && $r['client_secret'] === 'client-secret');
        $account = $this->user->stravaAccount()->first();
        $this->assertSame(777, $account->athlete_id);
        $this->assertSame('Jacques P', $account->displayName());
        $this->assertSame('access-1', $account->access_token);
        $this->assertSame(['read', 'activity:read_all', 'activity:write'], $account->scopes);
        $this->assertNotSame('refresh-1', DB::table('strava_accounts')->value('refresh_token'));
    }

    public function test_callback_without_upload_permission_warns_and_posting_is_refused(): void
    {
        Http::fake([self::OAUTH.'/token' => Http::response($this->tokenResponse())]);

        $this->actingAs($this->user)->withSession(['strava_oauth_state' => 's'])
            ->get(route('strava.callback', ['state' => 's', 'code' => 'c', 'scope' => 'read']))
            ->assertSessionHas('strava.level', 'warning');

        $this->assertFalse($this->user->stravaAccount()->first()->canPost());
    }

    public function test_an_expiring_token_is_refreshed_and_the_rotated_refresh_token_saved(): void
    {
        $account = StravaAccount::factory()->for($this->user)->expired()->create(['refresh_token' => 'old-refresh']);
        Http::fake([self::OAUTH.'/token' => Http::response([
            'token_type' => 'Bearer', 'access_token' => 'new-access', 'refresh_token' => 'new-refresh',
            'expires_at' => now()->addHours(6)->timestamp, 'expires_in' => 21600,
        ])]);

        $token = app(StravaService::class)->accessToken($account);

        $this->assertSame('new-access', $token);
        Http::assertSent(fn (Request $r) => $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'old-refresh');
        $this->assertSame('new-refresh', $account->fresh()->refresh_token);
    }

    // ── Posting ──────────────────────────────────────────────────────────────

    public function test_posting_uploads_a_strength_json_with_strava_exercises_calories_and_time(): void
    {
        $session = $this->finishedSession();
        StravaAccount::factory()->for($this->user)->create(['default_visibility' => 'followers_only']);
        Http::fake([self::API.'/uploads' => Http::response(
            ['id' => 55, 'id_str' => '55', 'external_id' => 'x', 'error' => null, 'status' => 'Your activity is still being processed.', 'activity_id' => null],
            201,
            ['X-RateLimit-Limit' => '200,2000', 'X-RateLimit-Usage' => '3,40'],
        )]);

        Livewire::actingAs($this->user)->test(SessionDetail::class, ['session' => $session])
            ->assertSet('stravaName', 'Upper (strength) · Day 1')
            ->call('postToStrava')
            ->assertSee('Strava is processing');

        Http::assertSent(function (Request $r) {
            $parts = collect($r->data())->mapWithKeys(fn ($p) => [$p['name'] => $p['contents']]);
            $doc = json_decode($parts['file'], true);
            $bench = collect($doc['sets'])->where('exercise_type', 'BARBELL_BENCH_PRESS')->values();

            return $r->url() === self::API.'/uploads' && $r->hasHeader('Authorization')
                && $parts['data_type'] === 'json' && $parts['sport_type'] === 'WeightTraining' && $parts['visibility'] === 'followers_only'
                && $parts['name'] === 'Upper (strength) · Day 1' && str_contains($parts['description'], 'Barbell bench press: 2 × 7, 6 @ 60 kg')
                && $doc['version'] === '1.0' && $doc['elapsed_time'] === 3600 && $doc['utc_offset'] === 7200 && $doc['total_calories'] === 360
                && $doc['start_time'] === '2026-12-01T07:00:00+02:00' && count($doc['sets']) === 3
                && $bench->count() === 2 && $bench[0]['weight'] == 60 && $bench[0]['repetitions'] === 7
                && collect($doc['sets'])->contains('exercise_type', 'MACHINE_CHEST_SUPPORTED_ROW');
        });
        $session->refresh();
        $this->assertSame('processing', $session->strava_status);
        $this->assertSame('55', $session->strava_upload_id);
        $this->assertSame([200, 2000], app(StravaClient::class)->rateLimit()['limit']);
    }

    public function test_polling_marks_the_workout_posted_once_strava_creates_the_activity(): void
    {
        $session = $this->finishedSession();
        $session->update(['strava_status' => 'processing', 'strava_upload_id' => '55']);
        StravaAccount::factory()->for($this->user)->create();
        Http::fake([self::API.'/uploads/55' => Http::response(['id' => 55, 'error' => null, 'status' => 'Your activity is ready.', 'activity_id' => 9876543210])]);

        Livewire::actingAs($this->user)->test(SessionDetail::class, ['session' => $session])
            ->call('checkStrava')
            ->assertSee('View on Strava');

        $this->assertSame('posted', $session->fresh()->strava_status);
        $this->assertSame('https://www.strava.com/activities/9876543210', $session->fresh()->stravaUrl());
    }

    public function test_a_rejected_upload_is_marked_failed_with_a_readable_reason_and_can_be_retried(): void
    {
        $session = $this->finishedSession();
        $session->update(['strava_status' => 'processing', 'strava_upload_id' => '55']);
        $account = StravaAccount::factory()->for($this->user)->create();
        Http::fake([self::API.'/uploads/55' => Http::response([
            'id' => 55, 'status' => 'There was an error processing your activity.', 'activity_id' => null,
            'error' => 'pt-workout-1.json duplicate of <a href="/activities/21234316">activity 21234316</a>',
        ])]);

        app(StravaService::class)->checkUpload($session, $account);

        $this->assertSame('failed', $session->strava_status);
        $this->assertSame('pt-workout-1.json duplicate of activity 21234316', $session->strava_error);
        $this->assertTrue($session->canPostToStrava());
    }

    public function test_a_workout_without_logged_sets_is_posted_as_a_manual_activity(): void
    {
        $session = app(WorkoutService::class)->start(app(ProgramService::class)->workoutFor('2026-12-01'), null, 80.0);
        $session = app(WorkoutService::class)->finish($session, []);
        $account = StravaAccount::factory()->for($this->user)->create();
        Http::fake([self::API.'/activities' => Http::response(['id' => 31, 'name' => 'x'], 201)]);

        app(StravaService::class)->post($session, $account);

        Http::assertSent(fn (Request $r) => $r->url() === self::API.'/activities' && $r['sport_type'] === 'WeightTraining'
            && $r['elapsed_time'] === 60 && $r['start_date_local'] === '2026-12-01T07:00:00Z');
        $this->assertSame('posted', $session->fresh()->strava_status);
        $this->assertSame('31', $session->fresh()->strava_activity_id);
    }

    public function test_an_api_error_marks_the_post_failed_and_tells_the_athlete(): void
    {
        $session = $this->finishedSession();
        StravaAccount::factory()->for($this->user)->create();
        Http::fake([self::API.'/uploads' => Http::response(['message' => 'Rate Limit Exceeded'], 429)]);

        Livewire::actingAs($this->user)->test(SessionDetail::class, ['session' => $session])
            ->call('postToStrava')
            ->assertDispatched('toast', message: 'Strava rate limit reached – try again in 15 minutes.');

        $this->assertSame('failed', $session->fresh()->strava_status);
    }

    public function test_finishing_a_workout_posts_it_when_auto_post_is_on(): void
    {
        StravaAccount::factory()->for($this->user)->create(['auto_post' => true]);
        Http::fake([self::API.'/uploads' => Http::response(['id' => 8, 'error' => null, 'status' => 'processing', 'activity_id' => null], 201)]);
        $this->actingAs($this->user);
        $tracker = Livewire::test(Tracker::class)->call('start');
        $bench = WorkoutSession::active()->exercises()->orderBy('position')->first();
        $tracker->call('logSet', $bench->id, 1, ['weight' => 60, 'reps' => 7, 'rir' => 2]);

        $tracker->call('finish', 3, 4, 0, null);

        Http::assertSentCount(1);
        $this->assertSame('processing', WorkoutSession::latest('id')->first()->strava_status);
    }

    // ── Calories and exercise mapping ────────────────────────────────────────

    public function test_calories_use_the_lifting_rate_plus_each_cardio_block_at_its_own_rate(): void
    {
        $session = $this->finishedSession();
        $bike = Exercise::where('slug', 'stationary-bike')->first();
        $se = app(WorkoutService::class)->addExercise($session, $bike);
        $se->sets()->create(['set_number' => 1, 'duration_seconds' => 1800, 'completed_at' => $session->finished_at]);

        $built = app(StravaWorkoutBuilder::class)->build($session->fresh());

        // 80 kg: 30 min lifting × 4.5 MET = 180 kcal, 30 min bike × 5.5 MET = 220 kcal.
        $this->assertSame(400, $built['calories']);
        $this->assertContains('CARDIO_GENERIC', array_column($built['document']['sets'], 'exercise_type'));
    }

    public function test_every_library_exercise_maps_to_a_strava_exercise(): void
    {
        foreach (require database_path('data/exercises.php') as $e) {
            $this->assertArrayHasKey($e['slug'], StravaExercises::LIBRARY, $e['slug'].' has no Strava mapping');
            $this->assertTrue(StravaExercises::isValid(StravaExercises::LIBRARY[$e['slug']]), $e['slug'].' maps to an unknown Strava exercise');
        }
    }

    #[TestWith(['Cable kickback triceps', 'strength', ['triceps'], 'DUMBBELL_KICKBACK'])]
    #[TestWith(['Incline walk intervals', 'cardio', [], 'CARDIO_GENERIC'])]
    #[TestWith(['Seated row machine', 'strength', ['middle back'], 'ROW_GENERIC'])]
    #[TestWith(['Landmine thing', 'strength', ['side delts'], 'LATERAL_RAISE_GENERIC'])]
    public function test_exercises_outside_the_library_get_the_closest_strava_exercise(string $name, string $category, array $muscles, string $expected): void
    {
        $exercise = new Exercise(['slug' => 'custom', 'name' => $name, 'category' => $category, 'primary_muscles' => $muscles]);

        $this->assertSame($expected, StravaExercises::forExercise($exercise));
    }

    public function test_an_exercise_s_own_strava_type_wins_over_the_library_map(): void
    {
        $exercise = Exercise::where('slug', 'leg-press')->first();
        $exercise->strava_exercise_type = 'MACHINE_SINGLE_LEG_PRESS';

        $this->assertSame('MACHINE_SINGLE_LEG_PRESS', StravaExercises::forExercise($exercise));
    }

    public function test_claude_can_set_an_exercise_s_strava_type_but_only_from_strava_s_list(): void
    {
        TrainerServer::tool(Tools\UpsertExercise::class, ['slug' => 'leg-press', 'strava_exercise_type' => 'MACHINE_SINGLE_LEG_PRESS'])->assertOk();
        TrainerServer::tool(Tools\UpsertExercise::class, ['slug' => 'hack-squat', 'strava_exercise_type' => 'HACK_SQUAT_DELUXE'])
            ->assertHasErrors(['Unknown strava_exercise_type']);

        $this->assertSame('MACHINE_SINGLE_LEG_PRESS', Exercise::where('slug', 'leg-press')->value('strava_exercise_type'));
        $this->assertNull(Exercise::where('slug', 'hack-squat')->value('strava_exercise_type'));
    }

    // ── Settings ─────────────────────────────────────────────────────────────

    public function test_settings_offer_connect_with_strava_once_the_app_is_configured(): void
    {
        $this->actingAs($this->user)->get('/settings')->assertOk()->assertSee('Connect with Strava')->assertSee(route('strava.connect'));

        config(['services.strava.client_id' => null]);
        $this->get('/settings')->assertOk()->assertSee('STRAVA_CLIENT_ID')->assertDontSee('Connect with Strava');
    }

    public function test_disconnecting_revokes_the_token_on_strava_and_forgets_it(): void
    {
        StravaAccount::factory()->for($this->user)->create(['refresh_token' => 'refresh-x']);
        Http::fake([self::OAUTH.'/revoke' => Http::response('', 200)]);

        Livewire::actingAs($this->user)->test(Settings::class)->call('disconnectStrava');

        Http::assertSent(fn (Request $r) => $r->url() === self::OAUTH.'/revoke' && $r['token'] === 'refresh-x'
            && $r->hasHeader('Authorization', 'Basic '.base64_encode('4242:client-secret')));
        $this->assertDatabaseCount('strava_accounts', 0);
    }

    public function test_settings_save_auto_post_and_visibility(): void
    {
        $account = StravaAccount::factory()->for($this->user)->create();

        Livewire::actingAs($this->user)->test(Settings::class)
            ->set('stravaAutoPost', true)
            ->set('stravaVisibility', 'only_me')
            ->set('stravaVisibility', 'everyone')
            ->assertHasErrors('stravaVisibility');

        $this->assertTrue($account->fresh()->auto_post);
        $this->assertSame('only_me', $account->fresh()->default_visibility);
    }

    // ── Webhooks ─────────────────────────────────────────────────────────────

    public function test_webhook_handshake_echoes_the_challenge_only_for_the_right_verify_token(): void
    {
        $this->get('/strava/webhook?hub.mode=subscribe&hub.challenge=abc123&hub.verify_token=verify-me')
            ->assertOk()->assertExactJson(['hub.challenge' => 'abc123']);
        $this->get('/strava/webhook?hub.mode=subscribe&hub.challenge=abc123&hub.verify_token=wrong')->assertForbidden();
    }

    public function test_a_deauthorization_event_removes_the_account_once_strava_confirms_it(): void
    {
        $this->withoutDefer();
        $account = StravaAccount::factory()->for($this->user)->create(['athlete_id' => 777]);
        Http::fake([self::API.'/athlete' => Http::response(['message' => 'Authorization Error'], 401)]);

        $this->postJson('/strava/webhook', $this->event('athlete', 777, 'update', ['authorized' => 'false']))->assertOk();

        $this->assertModelMissing($account);
    }

    public function test_a_forged_deauthorization_event_is_ignored(): void
    {
        $this->withoutDefer();
        $account = StravaAccount::factory()->for($this->user)->create(['athlete_id' => 777]);
        Http::fake([self::API.'/athlete' => Http::response(['id' => 777])]);

        $this->postJson('/strava/webhook', $this->event('athlete', 777, 'update', ['authorized' => 'false']))->assertOk();

        $this->assertModelExists($account);
    }

    public function test_deleting_the_activity_on_strava_lets_the_workout_be_posted_again(): void
    {
        $this->withoutDefer();
        StravaAccount::factory()->for($this->user)->create(['athlete_id' => 777]);
        $session = $this->finishedSession();
        $session->update(['strava_status' => 'posted', 'strava_activity_id' => '4444']);
        Http::fake([self::API.'/activities/4444' => Http::response(['message' => 'Record Not Found'], 404)]);

        $this->postJson('/strava/webhook', $this->event('activity', 4444, 'delete'))->assertOk();

        $session->refresh();
        $this->assertNull($session->strava_activity_id);
        $this->assertTrue($session->canPostToStrava());
    }

    // ── Helpers ──────────────────────────────────────────────────────────────

    /** Day 1 upper session, 07:00–08:00 at 80 kg: bench 60×7, 60×6 and one chest-supported row set. */
    private function finishedSession(): WorkoutSession
    {
        $workouts = app(WorkoutService::class);
        $session = $workouts->start(app(ProgramService::class)->workoutFor('2026-12-01'), null, 80.0);
        [$bench, $row] = $session->exercises()->orderBy('position')->take(2)->get()->all();
        $this->travel(10)->minutes();
        $workouts->logSet($bench, 1, ['weight' => 60, 'reps' => 7, 'rir' => 2]);
        $this->travel(3)->minutes();
        $workouts->logSet($bench->fresh(), 2, ['weight' => 60, 'reps' => 6, 'rir' => 1]);
        $this->travel(5)->minutes();
        $workouts->logSet($row, 1, ['weight' => 70, 'reps' => 8, 'rir' => 2]);
        $this->travelTo(Carbon::parse('2026-12-01 08:00', 'Africa/Johannesburg'));

        return $workouts->finish($session->fresh(), ['rating' => 3]);
    }

    /** @return array<string, mixed> */
    private function tokenResponse(): array
    {
        return [
            'token_type' => 'Bearer', 'expires_at' => now()->addHours(6)->timestamp, 'expires_in' => 21600,
            'refresh_token' => 'refresh-1', 'access_token' => 'access-1',
            'athlete' => ['id' => 777, 'firstname' => 'Jacques', 'lastname' => 'P', 'profile_medium' => 'https://example.com/a.jpg'],
            'scope' => 'read activity:read_all activity:write',
        ];
    }

    /** @return array<string, mixed> */
    private function event(string $type, int $objectId, string $aspect, array $updates = []): array
    {
        return [
            'object_type' => $type, 'object_id' => $objectId, 'aspect_type' => $aspect, 'owner_id' => 777,
            'subscription_id' => 1, 'event_time' => now()->timestamp, 'updates' => $updates,
        ];
    }
}
