<?php

namespace Tests\Feature;

use App\Mcp\Prompts\LineUpPhotos;
use App\Mcp\Prompts\NoGymWorkout;
use App\Mcp\Prompts\SortPhotos;
use App\Mcp\Prompts\WeeklyCheckin;
use App\Mcp\Servers\TrainerServer;
use App\Mcp\Tools;
use App\Models\CoachNote;
use App\Models\Gym;
use App\Models\NutritionTarget;
use App\Models\PlannedWorkout;
use App\Models\ProgressPhoto;
use App\Services\ImageService;
use App\Services\ProgramService;
use App\Services\WorkoutService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;

class McpTest extends PtTestCase
{
    public function test_http_endpoint_requires_token(): void
    {
        config(['pt.mcp_token' => str_repeat('a', 40)]);
        $init = ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'initialize', 'params' => ['protocolVersion' => '2025-06-18', 'capabilities' => new \stdClass, 'clientInfo' => ['name' => 'test', 'version' => '1']]];

        $this->postJson('/mcp', $init)->assertStatus(401);
        $this->postJson('/mcp', $init, ['Authorization' => 'Bearer wrong'])->assertStatus(401);
        $this->postJson('/mcp', $init, ['Authorization' => 'Bearer '.str_repeat('a', 40), 'Accept' => 'application/json, text/event-stream'])->assertOk()->assertSee('PT Coach');
        $this->postJson('/mcp/'.str_repeat('a', 40), $init, ['Accept' => 'application/json, text/event-stream'])->assertOk();
        $this->postJson('/mcp/'.str_repeat('b', 40), $init)->assertStatus(401);
    }

    public function test_read_tools(): void
    {
        TrainerServer::tool(Tools\GetOverview::class)->assertOk()->assertSee('Upper (strength)');
        TrainerServer::tool(Tools\GetProgram::class)->assertOk()->assertSee('Double progression');
        TrainerServer::tool(Tools\GetWorkouts::class, ['from' => 'day 29', 'to' => 'day 35'])->assertOk()->assertSee('Last set to failure');
        TrainerServer::tool(Tools\GetSessions::class)->assertOk();
        TrainerServer::tool(Tools\GetFeedback::class)->assertOk()->assertSee('swaps');
        TrainerServer::tool(Tools\GetExerciseHistory::class, ['exercise' => 'barbell-bench-press'])->assertOk()->assertSee('next_planned');
        TrainerServer::tool(Tools\ListExercises::class, ['muscle' => 'chest'])->assertOk()->assertSee('pec-deck');
        TrainerServer::tool(Tools\GetBodyMetrics::class)->assertOk()->assertSee('calorie_rule');
        TrainerServer::tool(Tools\GetBodyScans::class)->assertOk()->assertSee('36.3');
        TrainerServer::tool(Tools\GetGyms::class)->assertOk()->assertSee('hack_squat');
        TrainerServer::tool(Tools\GetStrengthTests::class)->assertOk();
        TrainerServer::tool(Tools\ListProgressPhotos::class)->assertOk();
        TrainerServer::tool(Tools\GetProgressPhotos::class)->assertOk()->assertSee('No progress photos');
        TrainerServer::tool(Tools\GetScanScreenshots::class)->assertOk();
    }

    public function test_claude_can_replace_a_day_for_a_home_workout(): void
    {
        TrainerServer::tool(Tools\SetWorkout::class, [
            'date' => 'today', 'title' => 'Home dumbbell upper', 'notes' => 'No gym today – dumbbells to 20 kg.',
            'exercises' => [
                ['exercise' => 'dumbbell-floor-press', 'sets' => 4, 'reps' => '10-15', 'rir' => '1-2', 'weight' => 20],
                ['exercise' => 'one-arm-dumbbell-row', 'sets' => 4, 'reps' => '10-12', 'weight' => 20],
                ['exercise' => 'Dumbbell lateral raise', 'sets' => 3, 'reps' => '15-20', 'weight' => 8, 'technique' => 'Myo-reps on the last set'],
                ['exercise' => 'plank', 'sets' => 3, 'seconds' => 45],
            ],
        ])->assertOk()->assertSee('Home dumbbell upper');

        $w = PlannedWorkout::whereDate('date', '2026-12-01')->first();
        $this->assertTrue($w->is_custom);
        $this->assertSame('claude', $w->source);
        $this->assertSame(4, $w->exercises()->count());
        $this->assertSame(1, CoachNote::where('title', 'like', 'Changed%')->count());

        // Regeneration keeps Claude's day.
        app(ProgramService::class)->generate(1, 7);
        $this->assertSame('Home dumbbell upper', $w->fresh()->title);

        $this->actingAs($this->user)->get('/today')->assertSee('Home dumbbell upper')->assertSee('Built by Claude');

        TrainerServer::tool(Tools\SetWorkout::class, ['date' => 'today', 'title' => 'x', 'exercises' => [['exercise' => 'unicorn-press']]])
            ->assertHasErrors(["Unknown exercise 'unicorn-press'"]);
    }

    public function test_set_workout_saves_weights_that_exist_and_shows_what_the_tracker_starts_with(): void
    {
        TrainerServer::tool(Tools\SetWorkout::class, ['date' => 'today', 'title' => 'Upper', 'exercises' => [
            ['exercise' => 'dumbbell-bench-press', 'reps' => '8-10', 'weight' => 22.5],
            ['exercise' => 'cable-curl', 'reps' => '12', 'target_weight' => 12.5],
            ['exercise' => 'plank', 'seconds' => 45],
        ]])->assertOk()
            ->assertSee('"tracker_starts_at": "22 kg × 10"')
            ->assertSee('"tracker_starts_at": "12.5 kg × 12"')
            ->assertSee('dumbbell-bench-press: 22.5 → 22 kg (dumbbells only exist in whole kilos)');
        $press = PlannedWorkout::whereDate('date', '2026-12-01')->first()->exercises()->first();

        TrainerServer::tool(Tools\UpdateWorkoutExercise::class, ['planned_exercise_id' => $press->id, 'weight' => 27.5])->assertOk();
        $this->assertSame(27.0, $press->fresh()->target_weight);

        TrainerServer::tool(Tools\SetTargetWeights::class, ['exercise' => 'dumbbell-bench-press', 'weight' => 17.5])->assertOk()->assertSee('17.5 → 17 kg');
        $this->assertSame(17.0, $press->fresh()->target_weight);

        TrainerServer::tool(Tools\UpdateWorkoutExercise::class, ['planned_exercise_id' => $press->id, 'exercise' => 'pec-deck'])->assertHasErrors(['Give a weight for pec-deck too']);
        $this->assertSame('dumbbell-bench-press', $press->fresh()->exercise->slug);
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function incompleteLifts(): array
    {
        return [
            'no weight' => [['exercise' => 'cable-curl', 'reps' => '10-12'], 'cable-curl needs a weight'],
            'no reps' => [['exercise' => 'cable-curl', 'weight' => 20], 'cable-curl needs reps'],
            'decimal comma' => [['exercise' => 'cable-curl', 'reps' => '10', 'weight' => '22,5'], 'weight must be a plain number of kg'],
            'reps per set' => [['exercise' => 'cable-curl', 'reps' => '12, 10, 8', 'weight' => 20], 'reps must look like'],
        ];
    }

    /** @param array<string, mixed> $lift */
    #[DataProvider('incompleteLifts')]
    public function test_set_workout_refuses_a_lift_the_tracker_could_not_pre_fill(array $lift, string $message): void
    {
        $before = PlannedWorkout::whereDate('date', '2026-12-01')->value('title');

        TrainerServer::tool(Tools\SetWorkout::class, ['date' => 'today', 'title' => 'New', 'exercises' => [$lift]])->assertHasErrors([$message]);

        $this->assertSame($before, PlannedWorkout::whereDate('date', '2026-12-01')->value('title'));
    }

    public function test_a_planned_weight_never_exceeds_the_athletes_cap(): void
    {
        TrainerServer::tool(Tools\SetLimitations::class, ['limitations' => [['joint' => 'wrist', 'caps' => ['dumbbell-bench-press' => 12.5]]]])->assertOk();

        TrainerServer::tool(Tools\SetWorkout::class, ['date' => 'today', 'title' => 'Upper', 'exercises' => [['exercise' => 'dumbbell-bench-press', 'reps' => '8-10', 'weight' => 20]]])
            ->assertOk()->assertSee('20 → 12 kg (the athlete\'s cap is 12.5 kg)');

        $this->assertSame(12.0, PlannedWorkout::whereDate('date', '2026-12-01')->first()->exercises()->first()->target_weight);
    }

    public function test_weights_claude_set_survive_a_rebuild_until_they_are_reset(): void
    {
        $weight = fn (): ?float => PlannedWorkout::where('day_number', 1)->first()->exercises()->whereHas('exercise', fn ($q) => $q->where('slug', 'barbell-bench-press'))->first()->target_weight;
        TrainerServer::tool(Tools\SetTargetWeights::class, ['exercise' => 'barbell-bench-press', 'weight' => 70])->assertOk();

        TrainerServer::tool(Tools\UpdateTemplate::class, ['cycle_day' => 7, 'exercises' => [['exercise' => 'cable-curl', 'sets' => 3, 'reps' => '12-15']]])
            ->assertOk()->assertSee('without_weight');
        $this->assertSame(70.0, $weight());

        TrainerServer::tool(Tools\RegenerateProgram::class, ['reset_custom' => true])->assertOk();
        $this->assertNull($weight());
    }

    public function test_set_target_weights_reports_an_exercise_that_is_not_planned(): void
    {
        TrainerServer::tool(Tools\SetTargetWeights::class, ['exercise' => 'battle-ropes', 'weight' => 10])->assertHasErrors(['Nothing changed']);
    }

    public function test_a_weight_changed_during_a_workout_reaches_the_tracker_unless_the_lift_was_started(): void
    {
        $workouts = app(WorkoutService::class);
        $session = $workouts->start(app(ProgramService::class)->workoutFor('2026-12-01'), null, null);
        [$bench, $row] = $session->exercises()->with('exercise')->orderBy('position')->limit(2)->get()->all();
        $workouts->logSet($bench, 1, ['weight' => 60, 'reps' => 7]);
        $before = $bench->fresh()->target_weight;

        TrainerServer::tool(Tools\SetTargetWeights::class, ['exercise' => $row->exercise->slug, 'weight' => 42.5])->assertOk()->assertSee('running_workout_updated');
        TrainerServer::tool(Tools\SetTargetWeights::class, ['exercise' => $bench->exercise->slug, 'weight' => 80])->assertOk()->assertDontSee('running_workout_updated');

        $this->assertSame(42.5, $row->fresh()->target_weight);
        $this->assertSame($before, $bench->fresh()->target_weight);
    }

    public function test_replacing_a_workout_that_is_already_running_warns_that_it_keeps_the_old_plan(): void
    {
        app(WorkoutService::class)->start(app(ProgramService::class)->workoutFor('2026-12-01'), null, null);

        TrainerServer::tool(Tools\SetWorkout::class, ['date' => 'today', 'title' => 'New', 'exercises' => [['exercise' => 'cable-curl', 'reps' => '10', 'weight' => 20]]])
            ->assertOk()->assertSee('has already started');
    }

    public function test_write_tools(): void
    {
        $pe = PlannedWorkout::where('day_number', 2)->first()->exercises()->first();
        TrainerServer::tool(Tools\UpdateWorkoutExercise::class, ['planned_exercise_id' => $pe->id, 'exercise' => 'leg-press', 'reps' => '10-12', 'weight' => 120, 'notes' => 'Knee: shorter range'])->assertOk();
        $this->assertSame('leg-press', $pe->fresh()->exercise->slug);
        $this->assertEquals(120, $pe->fresh()->target_weight);

        TrainerServer::tool(Tools\SetTargetWeights::class, ['exercise' => 'barbell-bench-press', 'weight' => 70, 'from' => 'day 1', 'to' => 'day 28'])->assertOk()->assertSee('"updated": 4');

        TrainerServer::tool(Tools\UpsertGym::class, ['name' => 'Virgin Active', 'equipment' => ['barbell', 'flat_bench', 'dumbbells', 'leg_press', 'cable_station'], 'equipment_notes' => ['dumbbells' => '2.5–50 kg']])->assertOk();
        $this->assertTrue(Gym::where('name', 'Virgin Active')->first()->has('leg_press'));
        TrainerServer::tool(Tools\ListExercises::class, ['gym' => 'Virgin Active'])->assertOk()->assertSee('dumbbell-bench-press')->assertDontSee('"slug": "hack-squat"');

        TrainerServer::tool(Tools\SetNutritionTarget::class, ['calories' => 3150, 'carbs' => 430, 'reason' => 'Under +0.2 kg two weeks running'])->assertOk();
        $this->assertSame(3150, NutritionTarget::forDate('2026-12-01')->calories);

        TrainerServer::tool(Tools\UpsertExercise::class, ['name' => 'Sissy squat (assisted)', 'primary_muscles' => ['quads'], 'region' => 'lower', 'load_type' => 'bodyweight', 'instructions' => ['Hold a post', 'Lean back', 'Stand up']])->assertOk()->assertSee('sissy-squat-assisted');

        TrainerServer::tool(Tools\UpdateTemplate::class, ['cycle_day' => 7, 'exercises' => [
            ['exercise' => 'cable-lateral-raise', 'sets' => 5, 'reps' => '15-20', 'extra_set_in_intensification' => true],
            ['exercise' => 'cable-curl', 'sets' => 3, 'reps' => '12-15'],
        ], 'reason' => 'More side-delt volume'])->assertOk();
        $this->assertSame(2, PlannedWorkout::where('day_number', 35)->first()->exercises()->count());

        TrainerServer::tool(Tools\RecordBodyScan::class, ['date' => '2027-01-19', 'weight' => 75.4, 'body_fat_pct' => 13.8, 'fat_mass' => 10.4, 'ffm' => 65.0, 'smm' => 37.3, 'ecw' => 17.6, 'tbw' => 47.6, 'phase_angle' => 7.2, 'analysis' => 'Solid lean gain.'])
            ->assertOk()->assertSee('lean_share');

        TrainerServer::tool(Tools\AddCoachNote::class, ['title' => 'Week 1 review', 'body' => 'Great start.', 'type' => 'weekly_review', 'pinned' => true])->assertOk();
        TrainerServer::tool(Tools\LogDaily::class, ['weight' => 73.6, 'sleep_hours' => 7.5, 'waist' => 80])->assertOk();
        TrainerServer::tool(Tools\RegenerateProgram::class, ['from' => 'day 50'])->assertOk();
    }

    public function test_photos_round_trip(): void
    {
        Storage::fake('local');
        $file = UploadedFile::fake()->image('front.jpg', 1200, 1600);
        $stored = app(ImageService::class)->store($file, 'progress/2026-12-01');
        $p = ProgressPhoto::create($stored + ['date' => '2026-12-01', 'pose' => 'front', 'weight' => 73.2]);

        TrainerServer::tool(Tools\GetProgressPhotos::class, ['date' => 'latest'])->assertOk()->assertSee('pose: front');
        TrainerServer::tool(Tools\SavePhotoAnalysis::class, ['date' => '2026-12-01', 'photo_ids' => [$p->id], 'summary' => 'Baseline set.', 'overall_score' => 62,
            'regions' => [['region' => 'shoulders', 'score' => 6, 'change' => 'no baseline', 'notes' => 'Side delts lag'], ['region' => 'forearms', 'score' => 5]], 'actions' => ['Add 2 lateral-raise sets']])->assertOk();
        $this->actingAs($this->user)->get('/photos')->assertOk()->assertSee('Baseline set.')->assertSee('62/100')->assertSee('forearms');
    }

    public function test_claude_sorts_unsorted_photos_with_its_own_labels(): void
    {
        Storage::fake('local');
        $stored = app(ImageService::class)->store(UploadedFile::fake()->image('a.jpg', 900, 1200), 'progress/2026-12-01');
        $a = ProgressPhoto::create($stored + ['date' => '2026-12-01']);
        $b = ProgressPhoto::create($stored + ['date' => '2026-12-01']);

        TrainerServer::tool(Tools\GetProgressPhotos::class, ['unsorted' => true])->assertOk()->assertSee("Photo {$a->id}")->assertSee('pose: UNSORTED');

        // Unknown labels are rejected for the whole batch.
        TrainerServer::tool(Tools\SortProgressPhotos::class, ['photos' => [['id' => $a->id, 'pose' => 'front'], ['id' => $b->id, 'scene' => 'bathroom_mirror']]])
            ->assertHasErrors(["Unknown scene 'bathroom_mirror'"]);
        $this->assertNull($a->fresh()->pose);

        TrainerServer::tool(Tools\UpsertPhotoLabel::class, ['kind' => 'scene', 'name' => 'Bathroom mirror', 'description' => 'White tiles, mirror selfie'])->assertOk()->assertSee('"key": "bathroom_mirror"');
        TrainerServer::tool(Tools\UpsertPhotoLabel::class, ['kind' => 'lighting', 'key' => 'evening_downlight', 'name' => 'Evening downlight'])->assertOk();
        TrainerServer::tool(Tools\UpsertPhotoLabel::class, ['kind' => 'pose', 'name' => 'Lat spread'])->assertOk();

        TrainerServer::tool(Tools\SortProgressPhotos::class, ['photos' => [
            ['id' => $a->id, 'pose' => 'front', 'scene' => 'bathroom_mirror', 'lighting' => 'evening_downlight'],
            ['id' => $b->id, 'pose' => 'lat_spread', 'scene' => 'bathroom_mirror', 'lighting' => 'evening_downlight', 'notes' => 'Pumped'],
        ]])->assertOk()->assertSee('"still_unsorted": 0');

        $this->assertSame(['lat_spread', 'bathroom_mirror', 'evening_downlight', 'Pumped'], [$b->fresh()->pose, $b->fresh()->scene, $b->fresh()->lighting, $b->fresh()->notes]);
        TrainerServer::tool(Tools\ListProgressPhotos::class)->assertOk()->assertSee('"unsorted": 0')->assertSee('Bathroom mirror · Evening downlight');
        $this->actingAs($this->user)->get('/photos')->assertOk()->assertSee('Lat spread');
    }

    public function test_claude_marks_landmarks_in_the_pixels_of_the_image_it_saw(): void
    {
        Storage::fake('local');
        $stored = app(ImageService::class)->store(UploadedFile::fake()->image('a.jpg', 900, 1200), 'progress/2026-12-01');
        $photo = ProgressPhoto::create($stored + ['date' => '2026-12-01', 'pose' => 'front']);

        TrainerServer::tool(Tools\GetProgressPhotos::class, ['unmarked' => true, 'max_px' => 600])->assertOk()
            ->assertSee("Photo {$photo->id}")->assertSee('image 450×600 px')->assertSee('landmarks: NOT MARKED');

        TrainerServer::tool(Tools\SortProgressPhotos::class, ['photos' => [['id' => $photo->id, 'landmarks' => [
            'image_width' => 450, 'image_height' => 600, 'head_top' => [225, 60], 'ankle_left' => [180, 570], 'knee_left' => [999, 400], 'elbow' => [1, 1],
        ]]]])->assertOk();

        // Stored as fractions of the image; points off the image and unknown landmarks are dropped.
        $this->assertSame(['head_top' => [0.5, 0.1], 'ankle_left' => [0.4, 0.95]], $photo->fresh()->landmarks);
        TrainerServer::tool(Tools\GetProgressPhotos::class, ['unmarked' => true])->assertSee('No photos match');
    }

    public function test_prompts(): void
    {
        TrainerServer::prompt(WeeklyCheckin::class)->assertOk()->assertSee('weekly check-in');
        TrainerServer::prompt(NoGymWorkout::class, ['equipment' => 'bands'])->assertOk()->assertSee('bands');
        TrainerServer::prompt(SortPhotos::class)->assertOk()->assertSee('sort_progress_photos');
        TrainerServer::prompt(LineUpPhotos::class)->assertOk()->assertSee('unmarked=true');
    }
}
