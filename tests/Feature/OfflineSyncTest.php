<?php

namespace Tests\Feature;

use App\Models\SessionExercise;
use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Services\WorkoutService;

class OfflineSyncTest extends PtTestCase
{
    private function startWorkout(): WorkoutSession
    {
        return app(WorkoutService::class)->start(app(ProgramService::class)->workoutFor('2026-12-01'), null, 73.4);
    }

    private function firstExercise(WorkoutSession $session): SessionExercise
    {
        return $session->exercises()->orderBy('position')->first();
    }

    /** @return array{se: int, n: int, at: int, data: array<string, mixed>} */
    private function item(SessionExercise $se, int $n, int $secondsAgo): array
    {
        return ['se' => $se->id, 'n' => $n, 'at' => now()->subSeconds($secondsAgo)->getTimestampMs(), 'data' => ['weight' => '60', 'reps' => '7', 'rir' => 2, 'is_failure' => false]];
    }

    public function test_sets_logged_offline_keep_their_real_time_and_rest_timer(): void
    {
        $session = $this->startWorkout();
        $bench = $this->firstExercise($session);
        $rest = $bench->rest_seconds ?? $bench->exercise->defaultRest();
        $this->travel(10)->minutes();

        $this->actingAs($this->user)->postJson('/sync/sets', ['items' => [$this->item($bench, 2, 30), $this->item($bench, 1, 300)]])
            ->assertOk()
            ->assertExactJson(['synced' => [$bench->id.':1', $bench->id.':2'], 'rejected' => []]);

        $sets = $bench->sets()->orderBy('set_number')->get();
        $this->assertEquals([60.0, 60.0], $sets->pluck('weight')->all());
        $this->assertTrue($sets[0]->completed_at->equalTo(now()->subSeconds(300)->startOfSecond()));
        $this->assertTrue($session->fresh()->rest_ends_at->equalTo(now()->subSeconds(30)->addSeconds($rest)->startOfSecond()), 'rest runs from when the set was done');
    }

    public function test_a_set_synced_after_its_rest_is_over_starts_no_timer(): void
    {
        $session = $this->startWorkout();
        $bench = $this->firstExercise($session);
        $this->travel(30)->minutes();

        $this->actingAs($this->user)->postJson('/sync/sets', ['items' => [$this->item($bench, 1, 1200)]])->assertOk();

        $this->assertNull($session->fresh()->rest_ends_at);
    }

    public function test_client_times_outside_the_session_are_clamped(): void
    {
        $session = $this->startWorkout();
        $bench = $this->firstExercise($session);
        $this->travel(5)->minutes();

        $this->actingAs($this->user)->postJson('/sync/sets', ['items' => [$this->item($bench, 1, 86400), $this->item($bench, 2, -3600)]])->assertOk();

        $sets = $bench->sets()->orderBy('set_number')->get();
        $this->assertTrue($sets[0]->completed_at->equalTo($session->started_at), 'not before the workout started');
        $this->assertTrue($sets[1]->completed_at->equalTo(now()->startOfSecond()), 'not in the future');
    }

    public function test_resending_the_same_set_does_not_move_the_workout_on(): void
    {
        $session = $this->startWorkout();
        $bench = $this->firstExercise($session);
        $items = array_map(fn (int $n): array => $this->item($bench, $n, 0), range(1, $bench->target_sets));

        $this->actingAs($this->user)->postJson('/sync/sets', ['items' => $items])->assertOk();
        $next = $session->fresh()->current_session_exercise_id;
        $this->assertNotSame($bench->id, $next);

        $this->postJson('/sync/sets', ['items' => [end($items)]])->assertOk();

        $this->assertSame($next, $session->fresh()->current_session_exercise_id);
        $this->assertSame($bench->target_sets, $bench->sets()->count());
    }

    public function test_sets_for_a_finished_workout_are_rejected(): void
    {
        $session = $this->startWorkout();
        $bench = $this->firstExercise($session);
        app(WorkoutService::class)->finish($session, []);

        $this->actingAs($this->user)->postJson('/sync/sets', ['items' => [$this->item($bench, 1, 0), ['se' => 999999, 'n' => 1, 'data' => []]]])
            ->assertOk()
            ->assertExactJson(['synced' => [], 'rejected' => [$bench->id.':1', '999999:1']]);

        $this->assertSame(0, $bench->sets()->count());
    }

    public function test_invalid_items_are_refused(): void
    {
        $bench = $this->firstExercise($this->startWorkout());

        $this->actingAs($this->user)->postJson('/sync/sets', ['items' => [['se' => $bench->id, 'n' => 0, 'data' => ['reps' => 'lots']]]])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['items.0.n', 'items.0.data.reps']);
        $this->postJson('/sync/sets', [])->assertUnprocessable()->assertJsonValidationErrors('items');
        $this->assertSame(0, $bench->sets()->count());
    }

    public function test_guests_cannot_sync(): void
    {
        $bench = $this->firstExercise($this->startWorkout());

        $this->signOut()->postJson('/sync/sets', ['items' => [$this->item($bench, 1, 0)]])->assertUnauthorized();

        $this->assertSame(0, $bench->sets()->count());
    }

    public function test_service_worker_is_served_uncached_with_the_build_version(): void
    {
        $response = $this->get('/sw.js')
            ->assertOk()
            ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
            ->assertHeader('Service-Worker-Allowed', '/');

        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('__PT_', $response->getContent());
        $this->assertMatchesRegularExpression("/const VERSION = '[0-9a-f]{12}';/", $response->getContent());
    }
}
