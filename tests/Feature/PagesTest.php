<?php

namespace Tests\Feature;

use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Services\WorkoutService;

class PagesTest extends PtTestCase
{
    public function test_guests_are_sent_to_login(): void
    {
        $this->signOut()->get('/')->assertRedirect('/login');
        $this->get('/login')->assertOk()->assertSee('Sign in');
    }

    public function test_every_page_renders(): void
    {
        $this->actingAs($this->user);
        foreach (['/', '/today', '/today/2026-12-03', '/today/2026-11-30', '/train', '/strength-test', '/exercises', '/exercises/hack-squat',
            '/photos', '/scans', '/progress', '/program', '/gyms', '/log', '/history', '/settings', '/more'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_dashboard_shows_day_one_and_plan(): void
    {
        $this->actingAs($this->user)->get('/')->assertSee('Day 1')->assertSee('Upper (strength)')->assertSee('Barbell bench press');
    }

    public function test_active_workout_and_finished_session_pages_render(): void
    {
        $this->actingAs($this->user);
        $svc = app(WorkoutService::class);
        $s = $svc->start(app(ProgramService::class)->workoutFor('2026-12-01'), null, 73.4);
        $se = $s->exercises()->first();
        $svc->logSet($se, 1, ['weight' => 60, 'reps' => 7, 'rir' => 2]);
        $this->get('/train')->assertOk()->assertSee('Barbell bench press')->assertSee('Log set');
        $svc->finish($s->fresh(), ['rating' => 3]);
        $this->get('/history/'.$s->id.'?finished=1')->assertOk()->assertSee('Workout done');
        $this->get('/progress')->assertOk();
        $this->get('/')->assertOk();
        $this->assertSame('completed', WorkoutSession::find($s->id)->status);
    }
}
