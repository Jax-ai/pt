<?php

namespace Tests\Feature;

use App\Livewire\Tracker;
use App\Models\DailyLog;
use App\Models\Exercise;
use App\Models\Gym;
use App\Models\WorkoutSession;
use App\Services\ProgramService;
use App\Services\ProgressionService;
use App\Services\WorkoutService;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

class TrackerTest extends PtTestCase
{
    public function test_full_workout_flow(): void
    {
        $this->actingAs($this->user);
        $gym = Gym::create(['name' => 'Main gym', 'equipment' => []]);

        $c = Livewire::test(Tracker::class)->set('gymId', $gym->id)->set('bodyweight', '73.4')->call('start');
        $s = WorkoutSession::active();
        $this->assertNotNull($s);
        $this->assertSame('Upper (strength)', $s->title);
        $this->assertEquals(73.4, DailyLog::whereDate('date', '2026-12-01')->value('weight'));
        $this->assertSame(7, $s->exercises()->count());

        $bench = $s->exercises()->orderBy('position')->first();
        $this->assertSame($bench->id, $s->current_session_exercise_id);
        foreach ([1, 2, 3] as $n) {
            $c->call('logSet', $bench->id, $n, ['weight' => 60, 'reps' => 7, 'rir' => 2]);
        }
        $bench->refresh();
        $this->assertSame('done', $bench->status);
        $s->refresh();
        $this->assertNotNull($s->rest_ends_at, 'rest timer started');
        $row0 = $s->exercises()->where('position', 2)->first();
        $this->assertSame($row0->id, $s->current_session_exercise_id, 'advanced to the next exercise in order');
        // A retried request (offline queue) must not advance again.
        $c->call('logSet', $bench->id, 3, ['weight' => 60, 'reps' => 7, 'rir' => 2]);
        $this->assertSame($row0->id, $s->fresh()->current_session_exercise_id);

        // Machine taken: do the lat pulldown next instead.
        $pulldown = $s->exercises()->whereHas('exercise', fn ($q) => $q->where('slug', 'wide-grip-lat-pulldown'))->first();
        $c->call('doNext', $pulldown->id);
        $this->assertSame($pulldown->id, $s->fresh()->current_session_exercise_id);

        // T-bar not available: swap with a reason.
        $row = $s->exercises()->whereHas('exercise', fn ($q) => $q->where('slug', 'chest-supported-row'))->first();
        $machineRow = Exercise::where('slug', 'machine-row')->first();
        $c->call('replace', $row->id, $machineRow->id, 'equipment_unavailable', 'No T-bar at this gym');
        $row->refresh();
        $this->assertSame($machineRow->id, $row->exercise_id);
        $this->assertSame('equipment_unavailable', $row->replacement_reason);
        $this->assertSame('chest-supported-row', $row->replacedExercise->slug);

        // Skip, add a set, reorder, add exercise, feedback.
        $fly = $s->exercises()->whereHas('exercise', fn ($q) => $q->where('slug', 'cable-fly-low-to-high'))->first();
        $c->call('skip', $fly->id, 'time', 'Ran out of time');
        $this->assertSame('skipped', $fly->fresh()->status);
        $c->call('addSet', $pulldown->id);
        $this->assertSame(3, $pulldown->fresh()->target_sets);
        $c->call('move', $pulldown->id, 1);
        $c->call('saveFeedback', $pulldown->id, 'Seat on 4');
        $this->assertSame('Seat on 4', $pulldown->fresh()->feedback);
        $c->call('addExercise', Exercise::where('slug', 'face-pull')->value('id'));
        $this->assertSame(8, $s->exercises()->count());
        $c->call('logSet', $pulldown->id, 1, ['weight' => 50, 'reps' => 10, 'rir' => 1]);
        $c->call('unlogSet', $pulldown->id, 1);
        $this->assertSame(0, $pulldown->sets()->count());

        $c->call('finish', 3, 4, 1, 'Good session')->assertRedirect();
        $s->refresh();
        $this->assertSame('completed', $s->status);
        $this->assertSame(3, $s->summary['sets']);
        $this->assertSame(1260, $s->summary['volume_kg']);
        $this->assertSame(1, $s->summary['replacements']);
    }

    public function test_progression_suggestions(): void
    {
        $this->actingAs($this->user);
        $c = Livewire::test(Tracker::class)->call('start');
        $s = WorkoutSession::active();
        $bench = $s->exercises()->orderBy('position')->first(); // 3 × 5–7
        foreach ([1, 2, 3] as $n) {
            $c->call('logSet', $bench->id, $n, ['weight' => 60, 'reps' => 7, 'rir' => 2]);
        }
        $c->call('finish', null, null, null, null);
        $ex = Exercise::where('slug', 'barbell-bench-press')->first();
        $prog = app(ProgressionService::class);

        $up = $prog->suggest($ex, 5, 7, '2-3', null);
        $this->assertSame('up', $up['kind']);
        $this->assertEquals(65, $up['weight'], 'barbells go up a 2.5 kg plate per side');

        $hack = Exercise::where('slug', 'hack-squat')->first();
        $this->assertEquals(5.0, $hack->progressionStep());
    }

    /** @return array<string, array{string, float, float}> */
    public static function plannedWeights(): array
    {
        return [
            'dumbbell' => ['dumbbell-bench-press', 22.5, 22.0],
            'barbell' => ['barbell-row', 62.5, 62.0],
            'cable keeps half kilos' => ['cable-curl', 22.5, 22.5],
        ];
    }

    #[DataProvider('plannedWeights')]
    public function test_the_tracker_starts_with_the_planned_weight_and_reps_instead_of_the_last_workout(string $slug, float $planned, float $expected): void
    {
        $this->trainBefore($slug, 40, 6);
        $plan = app(ProgramService::class)->setCustomWorkout('2026-12-01', ['title' => 'By Claude'], [['exercise' => $slug, 'sets' => 3, 'reps' => '10-12', 'weight' => $planned]]);
        $this->assertSame($expected, $plan->exercises->first()->target_weight);

        $c = Livewire::test(Tracker::class)->call('start');

        $this->assertSame([[$expected, 12], [$expected, 12], [$expected, 12]], $this->prefilledSets($c->html()));
        $c->assertSee('Going by your last workout');

        // A weight changed during the workout carries over; the reps stay as planned.
        $c->call('logSet', WorkoutSession::active()->exercises()->value('id'), 1, ['weight' => 18, 'reps' => 9]);
        $this->assertSame([[18.0, 9], [18.0, 12], [$expected, 12]], $this->prefilledSets($c->html()));
    }

    public function test_a_plan_without_a_weight_falls_back_to_the_last_workout(): void
    {
        $this->trainBefore('dumbbell-bench-press', 22, 10);
        app(ProgramService::class)->setCustomWorkout('2026-12-01', ['title' => 'By Claude'], [['exercise' => 'dumbbell-bench-press', 'sets' => 1, 'reps' => '8-12']]);

        $c = Livewire::test(Tracker::class)->call('start');

        $this->assertSame([[22.0, 12]], $this->prefilledSets($c->html()));
    }

    public function test_free_weight_suggestions_are_never_half_kilos(): void
    {
        $dumbbell = Exercise::where('slug', 'dumbbell-bench-press')->first();
        $barbell = Exercise::where('slug', 'barbell-row')->first();
        $progression = app(ProgressionService::class);
        $this->trainBefore($dumbbell->slug, 22, 12);
        $this->trainBefore($barbell->slug, 20, 5);

        $this->assertEquals(24, $progression->suggest($dumbbell, 8, 12, '2', null)['weight'], 'top of the range: next dumbbell');
        $this->assertEquals(20, $progression->suggest($dumbbell, 8, 12, '2', null, null, true)['weight'], 'deload: 24 kg − 10%, rounded down');
        $this->assertEquals(20, $progression->suggest($dumbbell, 14, 16, '2', null)['weight'], 'below the range: lighter');
        $this->assertEquals(15, $progression->suggest($barbell, 8, 12, '2', null)['weight'], 'below the range: at least one step');
    }

    public function test_no_rest_starts_after_the_last_set_of_the_workout(): void
    {
        app(ProgramService::class)->setCustomWorkout('2026-12-01', ['title' => 'Short'], [['exercise' => 'cable-curl', 'sets' => 2, 'reps' => '10', 'weight' => 20]]);
        $c = Livewire::test(Tracker::class)->call('start');
        $session = WorkoutSession::active();
        $curl = $session->exercises()->first();

        $c->call('logSet', $curl->id, 1, ['weight' => 20, 'reps' => 10]);
        $this->assertNotNull($session->fresh()->rest_ends_at);

        $c->call('logSet', $curl->id, 2, ['weight' => 20, 'reps' => 10])->assertSee('All exercises done');
        $this->assertNull($session->fresh()->rest_ends_at, 'also ends the rest that was still running');
    }

    public function test_skipping_the_last_open_exercise_ends_the_rest(): void
    {
        app(ProgramService::class)->setCustomWorkout('2026-12-01', ['title' => 'Short'], [
            ['exercise' => 'cable-curl', 'sets' => 1, 'reps' => '10'], ['exercise' => 'face-pull', 'sets' => 1, 'reps' => '15'],
        ]);
        $c = Livewire::test(Tracker::class)->call('start');
        $session = WorkoutSession::active();
        [$curl, $facePull] = $session->exercises()->orderBy('position')->get()->all();
        $c->call('logSet', $curl->id, 1, ['weight' => 20, 'reps' => 10]);
        $this->assertNotNull($session->fresh()->rest_ends_at);

        $c->call('skip', $facePull->id, 'time', null);

        $this->assertNull($session->fresh()->rest_ends_at);
    }

    public function test_superset_alternates_and_returns_to_the_first_exercise_after_each_round(): void
    {
        $c = Livewire::test(Tracker::class)->call('start');
        $s = WorkoutSession::active();
        [$a1, $a2] = $s->exercises()->where('superset', 'A')->orderBy('position')->get()->all(); // 2 sets each, last in the workout
        $c->call('setCurrent', $a1->id);

        $c->call('logSet', $a1->id, 1, ['weight' => 20, 'reps' => 10]);
        $this->assertSame($a2->id, $s->fresh()->current_session_exercise_id, 'straight on to A2');
        $this->assertNull($s->fresh()->rest_ends_at, 'no rest between the two');

        $c->call('logSet', $a2->id, 1, ['weight' => 15, 'reps' => 12]);
        $this->assertSame($a1->id, $s->fresh()->current_session_exercise_id, 'round done: back to A1');
        $this->assertNotNull($s->fresh()->rest_ends_at, 'rest after the round');

        $c->call('skipRest');
        $c->call('logSet', $a1->id, 2, ['weight' => 20, 'reps' => 10]);
        $this->assertSame($a2->id, $s->fresh()->current_session_exercise_id);
        $this->assertNull($s->fresh()->rest_ends_at);

        $c->call('logSet', $a2->id, 2, ['weight' => 15, 'reps' => 12]);
        $first = $s->exercises()->orderBy('position')->first();
        $this->assertSame($first->id, $s->fresh()->current_session_exercise_id, 'superset finished: on to the first exercise left');
        $this->assertSame(['done', 'done'], [$a1->fresh()->status, $a2->fresh()->status]);
    }

    public function test_late_synced_superset_set_does_not_pull_the_athlete_back(): void
    {
        $c = Livewire::test(Tracker::class)->call('start');
        $s = WorkoutSession::active();
        [$a1, $a2] = $s->exercises()->where('superset', 'A')->orderBy('position')->get()->all();
        $bench = $s->exercises()->orderBy('position')->first();
        $c->call('setCurrent', $a1->id);
        $c->call('logSet', $a1->id, 1, ['weight' => 20, 'reps' => 10]);
        $c->call('setCurrent', $bench->id);

        $c->call('logSet', $a2->id, 1, ['weight' => 15, 'reps' => 12]);

        $this->assertSame($bench->id, $s->fresh()->current_session_exercise_id);
    }

    public function test_only_one_active_session(): void
    {
        $this->actingAs($this->user);
        Livewire::test(Tracker::class)->call('start');
        Livewire::test(Tracker::class)->call('start');
        $this->assertSame(1, WorkoutSession::where('status', 'active')->count());
    }

    /** A finished freestyle workout with one set of this exercise. */
    private function trainBefore(string $slug, float $weight, int $reps): void
    {
        $workouts = app(WorkoutService::class);
        $session = $workouts->start(null, null, null, 'Before');
        $exercise = $workouts->addExercise($session, Exercise::where('slug', $slug)->firstOrFail(), 1);
        $workouts->logSet($exercise, 1, ['weight' => $weight, 'reps' => $reps]);
        $workouts->finish($session->fresh(), []);
        $this->travel(1)->minutes();
    }

    /** @return list<array{float, int}> weight and reps each set row starts with */
    private function prefilledSets(string $html): array
    {
        preg_match_all('/JSON\.parse\(\'(.*?)\'\)/', html_entity_decode($html), $matches);

        return collect($matches[1])
            ->map(fn (string $js): mixed => json_decode(json_decode('"'.$js.'"'), true))
            ->filter(fn (mixed $config): bool => isset($config['se'], $config['n']))
            ->map(fn (array $config): array => [(float) $config['weight'], $config['reps']])
            ->values()->all();
    }
}
