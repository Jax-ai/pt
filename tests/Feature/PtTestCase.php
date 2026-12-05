<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

abstract class PtTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-12-01 07:00', 'Africa/Johannesburg'));
        $this->user = User::first();
        // Athlete data is scoped to the signed-in user, so tests work as the seeded athlete unless they switch.
        $this->actingAs($this->user);
    }

    /** Continue as a guest (setUp signs in as the seeded athlete). */
    protected function signOut(): static
    {
        $this->app['auth']->forgetGuards();

        return $this;
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }
}
