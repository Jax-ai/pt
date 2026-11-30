<?php

namespace Tests\Feature;

use App\Models\SessionExercise;
use App\Services\ProgramService;
use App\Services\WorkoutService;
use App\Support\Supersets;
use Illuminate\Support\Collection;

class SupersetDisplayTest extends PtTestCase
{
    public function test_neighbouring_linked_exercises_share_a_labelled_block(): void
    {
        $blocks = Supersets::blocks($this->exercises([1 => null, 2 => 'A', 3 => 'A', 4 => 'B', 5 => 'B']));

        $this->assertSame([null, 'A', 'B'], $blocks->pluck('superset')->all());
        $this->assertSame([[1], [2, 3], [4, 5]], $blocks->map(fn ($b) => $b['items']->pluck('id')->all())->all());
        $this->assertSame(['B1', 'B2'], $blocks[2]['members']->keys()->all());
    }

    public function test_reordered_partners_keep_their_labels_in_separate_blocks(): void
    {
        $blocks = Supersets::blocks($this->exercises([1 => 'A', 2 => null, 3 => 'A']));

        $this->assertSame(['A', null, 'A'], $blocks->pluck('superset')->all());
        $this->assertSame(['A1' => 1, 'A2' => 3], $blocks[2]['members']->map->id->all());
    }

    public function test_a_letter_used_once_is_not_a_superset(): void
    {
        $blocks = Supersets::blocks($this->exercises([1 => 'A', 2 => null]));

        $this->assertSame([null, null], $blocks->pluck('superset')->all());
    }

    public function test_workout_screens_show_the_linked_exercises(): void
    {
        $this->actingAs($this->user);
        $this->get('/today')->assertOk()->assertSee('Superset A · A1 + A2');
        $this->get('/train')->assertOk()->assertSee('Superset A · A1 + A2');

        $workouts = app(WorkoutService::class);
        $session = $workouts->start(app(ProgramService::class)->workoutFor('2026-12-01'), null, null);
        $partner = $session->exercises()->where('superset', 'A')->orderBy('position')->get()->last();
        $workouts->setCurrent($session, $partner);

        $this->get('/train')->assertOk()
            ->assertSee('Alternate one set of each, then rest.')
            ->assertSee('aria-current="true"', false);

        $workouts->finish($session->fresh(), []);
        $this->get('/history/'.$session->id)->assertOk()->assertSee('Superset A · A1 + A2');
    }

    /** @param array<int, ?string> $supersets superset letter keyed by exercise id, in workout order */
    private function exercises(array $supersets): Collection
    {
        return collect($supersets)->map(fn (?string $letter, int $id) => (new SessionExercise)->forceFill(['id' => $id, 'superset' => $letter]))->values();
    }
}
