<?php

namespace Tests\Feature;

use App\Livewire\BodyScans;
use App\Livewire\DailyLogPage;
use App\Livewire\Settings;
use App\Livewire\Tracker;
use App\Mcp\Servers\TrainerServer;
use App\Mcp\Tools;
use App\Models\BodyScan;
use App\Models\DailyLog;
use App\Models\Exercise;
use App\Models\Phase;
use App\Models\PhotoLabel;
use App\Models\PlannedWorkout;
use App\Models\ProgressPhoto;
use App\Models\User;
use App\Models\WorkoutSession;
use App\Services\ProgressionService;
use App\Services\StatsService;
use App\Services\WorkoutService;
use App\Support\CurrentAthlete;
use App\Support\Goal;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Passport\Passport;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;

/** A second athlete uses the same app: their own data, goal, limitations and program, without touching the first. */
class MultiAthleteTest extends PtTestCase
{
    private const MCP_HEADERS = ['Accept' => 'application/json, text/event-stream'];

    private function secondAthlete(): User
    {
        return User::factory()->female()->goal(Goal::FatLoss)->create(['name' => 'Sam Second']);
    }

    /** @return array<string, mixed> */
    private function mcpCall(string $tool, array $arguments = []): array
    {
        return ['jsonrpc' => '2.0', 'id' => 2, 'method' => 'tools/call', 'params' => ['name' => $tool, 'arguments' => (object) $arguments]];
    }

    /** @return array<string, mixed> */
    private function fourWeekProgram(): array
    {
        return [
            'start' => '2026-12-07', 'days' => 28,
            'phases' => [
                ['key' => 'base', 'name' => 'Base', 'start_day' => 1, 'end_day' => 21, 'rir' => '2', 'set_mode' => 'as_listed', 'calories' => 1700, 'protein_min' => 120, 'protein_max' => 140, 'carbs' => 160, 'fat_min' => 50, 'fat_max' => 60],
                ['key' => 'deload', 'name' => 'Deload', 'start_day' => 22, 'end_day' => 28, 'rir' => '4', 'set_mode' => 'half', 'deload' => true],
            ],
            'split' => [
                ['cycle_day' => 1, 'name' => 'Lower body', 'type' => 'lift', 'exercises' => [
                    ['exercise' => 'leg-press', 'sets' => 3, 'reps' => '10-12'],
                    ['exercise' => 'hip-abduction-machine', 'sets' => 3, 'reps' => '12-15'],
                ]],
                ['cycle_day' => 3, 'name' => 'Upper body', 'type' => 'lift', 'exercises' => [['exercise' => 'lat-pulldown', 'sets' => 3, 'reps' => '10-12']]],
                ['cycle_day' => 5, 'name' => 'Cardio', 'type' => 'cardio', 'exercises' => [['exercise' => 'elliptical', 'sets' => 1, 'minutes' => '30-40']]],
            ],
            'reason' => 'Your first block: three days a week, cardio on day 5.',
        ];
    }

    public function test_a_new_athlete_starts_with_an_empty_app_of_their_own(): void
    {
        $this->actingAs($this->secondAthlete());

        $this->get('/')->assertOk()->assertSee('Getting started')->assertDontSee('Upper (strength)');
        $this->get('/program')->assertOk()->assertSee('No program yet');
        foreach (['/today', '/train', '/strength-test', '/exercises', '/exercises/hack-squat', '/photos', '/scans', '/progress', '/gyms', '/log', '/history', '/settings', '/more', '/physique'] as $url) {
            $this->get($url)->assertOk();
        }
    }

    public function test_another_athletes_records_are_not_found(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('progress/1/front.jpg', 'jpeg');
        $photo = ProgressPhoto::create(['date' => '2026-12-01', 'pose' => 'front', 'path' => 'progress/1/front.jpg']);
        $session = app(WorkoutService::class)->start(null, null, 73.0, 'Freestyle workout');
        $this->get(route('media.photo', $photo))->assertOk();

        $this->actingAs($this->secondAthlete());

        $this->get(route('history.show', $session))->assertNotFound();
        $this->get(route('media.photo', $photo))->assertNotFound();
    }

    public function test_offline_sync_rejects_another_athletes_exercises(): void
    {
        $session = app(WorkoutService::class)->start(null, null, 73.0, 'Freestyle workout');
        $bench = app(WorkoutService::class)->addExercise($session, Exercise::where('slug', 'barbell-bench-press')->firstOrFail());

        $this->actingAs($this->secondAthlete())->postJson('/sync/sets', ['items' => [['se' => $bench->id, 'n' => 1, 'data' => ['weight' => 50, 'reps' => 5]]]])
            ->assertOk()->assertExactJson(['synced' => [], 'rejected' => [$bench->id.':1']]);

        $this->actingAs($this->user);
        $this->assertSame(0, $bench->sets()->count());
    }

    public function test_new_rows_belong_to_the_signed_in_athlete_and_never_change_owner(): void
    {
        $second = $this->secondAthlete();
        $this->actingAs($second);

        $log = DailyLog::create(['date' => '2026-12-01', 'weight' => 61.5, 'user_id' => $this->user->id]);
        $log->update(['user_id' => $this->user->id, 'weight' => 61.2]);

        $this->assertSame($second->id, $log->fresh()->user_id);
        $this->assertSame(61.2, $log->fresh()->weight);
    }

    public function test_the_daily_log_saves_only_its_own_fields_for_the_signed_in_athlete(): void
    {
        DailyLog::create(['date' => '2026-12-01', 'weight' => 73.2]);
        $this->actingAs($this->secondAthlete());

        Livewire::test(DailyLogPage::class)->set('date', '2026-12-01')->set('f.weight', '61.5')
            ->set('f.user_id', $this->user->id)->set('f.date', '2026-11-01')->call('save')->assertHasNoErrors();

        $this->assertSame(61.5, DailyLog::whereDate('date', '2026-12-01')->value('weight'));
        $this->assertSame(1, DailyLog::count());
        $this->actingAs($this->user);
        $this->assertSame(73.2, DailyLog::whereDate('date', '2026-12-01')->value('weight'));
    }

    public function test_a_scan_keeps_only_screenshots_from_the_athletes_own_folder(): void
    {
        $second = $this->secondAthlete();
        $this->actingAs($second);
        $own = 'scans/'.$second->id.'/shot.jpg';

        Livewire::test(BodyScans::class)->call('add')->set('form.weight', '64')
            ->set('shots', [$own, 'scans/'.$this->user->id.'/shot.jpg', 'scans/'.$second->id.'/../../.env'])->call('save')->assertHasNoErrors();

        $this->assertSame([$own], BodyScan::sole()->screenshots);
    }

    public function test_the_static_mcp_token_works_as_the_first_account(): void
    {
        config(['pt.mcp_token' => str_repeat('a', 40)]);
        $this->secondAthlete();

        $this->signOut()->postJson('/mcp', $this->mcpCall('get_overview'), ['Authorization' => 'Bearer '.str_repeat('a', 40)] + self::MCP_HEADERS)
            ->assertOk()->assertSee('Upper (strength)');
    }

    public function test_an_oauth_token_works_as_its_own_athlete(): void
    {
        $second = $this->secondAthlete();
        Passport::actingAs($second, ['mcp:use'], 'api');

        $this->postJson('/mcp', $this->mcpCall('get_overview'), ['Authorization' => 'Bearer oauth-token'] + self::MCP_HEADERS)
            ->assertOk()->assertSee('Sam Second')->assertSee('has no program yet')->assertDontSee('Upper (strength)');
    }

    public function test_claude_builds_a_program_for_a_new_athlete_without_touching_the_first(): void
    {
        $phases = Phase::count();
        $planned = PlannedWorkout::count();
        $second = $this->secondAthlete();

        TrainerServer::actingAs($second)->tool(Tools\SetProgram::class, $this->fourWeekProgram())->assertOk()->assertSee('"planned_days": 28');

        $this->assertSame('2026-12-07', $second->fresh()->program_start->toDateString());
        $this->assertSame(['base', 'deload'], Phase::orderBy('start_day')->pluck('key')->all());
        $this->assertSame('Lower body', PlannedWorkout::whereDate('date', '2026-12-07')->value('title'));
        $this->assertSame('Cardio', PlannedWorkout::whereDate('date', '2026-12-11')->value('title'));
        $this->get('/program')->assertOk()->assertSee('28-day program');

        $this->actingAs($this->user);
        $this->assertSame($phases, Phase::count());
        $this->assertSame($planned, PlannedWorkout::count());
        $this->assertSame('Upper (strength)', PlannedWorkout::whereDate('date', '2026-12-01')->value('title'));
    }

    public function test_set_program_reports_overlapping_phases(): void
    {
        $program = $this->fourWeekProgram();
        $program['phases'][1]['start_day'] = 20;

        TrainerServer::actingAs($this->secondAthlete())->tool(Tools\SetProgram::class, $program)
            ->assertHasErrors(['Phases base and deload overlap on day 20.']);
        $this->assertSame(0, Phase::count());
    }

    public function test_set_program_needs_the_macros_with_phase_calories(): void
    {
        $program = $this->fourWeekProgram();
        $program['phases'][1]['calories'] = 1600;

        TrainerServer::actingAs($this->secondAthlete())->tool(Tools\SetProgram::class, $program)
            ->assertHasErrors(['Phase deload: give calories together with protein_min, carbs and fat_min']);
    }

    public function test_a_limitation_cap_holds_back_suggested_weights(): void
    {
        $second = $this->secondAthlete();
        TrainerServer::actingAs($second)->tool(Tools\SetLimitations::class, ['limitations' => [
            ['joint' => 'wrist', 'side' => 'left', 'pain_limit' => 2, 'notes' => 'Surgery: no heavy pressing', 'caps' => ['dumbbell-bench-press' => 10]],
        ]])->assertOk();

        $bench = Exercise::where('slug', 'dumbbell-bench-press')->firstOrFail();
        $suggestion = app(ProgressionService::class)->suggest($bench, 8, 12, '2', 20.0);

        $this->assertSame(10.0, $suggestion['weight']);
        $this->assertSame('cap', $suggestion['kind']);
        $this->assertSame(2, $second->fresh()->painLimit('wrist'));
    }

    public function test_set_limitations_rejects_unknown_exercises(): void
    {
        TrainerServer::actingAs($this->secondAthlete())->tool(Tools\SetLimitations::class, ['limitations' => [
            ['joint' => 'wrist', 'avoid' => ['no-such-lift']],
        ]])->assertHasErrors(['Unknown exercise slug(s): no-such-lift.']);
    }

    public function test_the_tracker_asks_for_pain_only_on_lifts_that_load_a_limited_joint(): void
    {
        $this->actingAs(User::factory()->limitation('wrist')->create());
        $component = Livewire::test(Tracker::class)->call('start');
        $session = WorkoutSession::active();

        $component->call('addExercise', Exercise::where('slug', 'leg-press')->value('id'))->assertDontSee('Wrist rule');
        $component->call('addExercise', Exercise::where('slug', 'dumbbell-bench-press')->value('id'))->assertSee('Wrist rule: up to 3/10');
        $bench = $session->exercises()->whereHas('exercise', fn ($q) => $q->where('slug', 'dumbbell-bench-press'))->firstOrFail();
        $component->call('savePain', $bench->id, 5);

        $this->assertSame(5, $bench->fresh()->pain);
    }

    public function test_an_athlete_sets_their_profile_and_limitations_in_settings(): void
    {
        $second = $this->secondAthlete();
        $this->actingAs($second);

        Livewire::test(Settings::class)
            ->set('profile.height_cm', '165')->set('profile.goal', 'weight_loss')->set('profile.start_weight', '72')
            ->set('profile.target_weight_min', '64')->set('profile.target_weight_max', '62')->call('saveProfile')->assertHasNoErrors()
            ->call('addLimitation')->set('limitations.0.side', 'left')->set('limitations.0.notes', 'Wrist surgery')->call('saveLimitations')->assertHasNoErrors();

        $second->refresh();
        $this->assertSame(Goal::WeightLoss, $second->goalEnum());
        $this->assertSame([62.0, 64.0], [$second->target_weight_min, $second->target_weight_max]);
        $this->assertSame('Left wrist pain', $second->painLabel());
    }

    public function test_settings_rejects_an_unknown_goal(): void
    {
        $this->actingAs($this->secondAthlete());

        Livewire::test(Settings::class)->set('profile.goal', 'shred')->call('saveProfile')->assertHasErrors(['profile.goal' => 'in']);
    }

    public function test_only_the_first_account_sees_the_static_mcp_token(): void
    {
        config(['pt.mcp_token' => str_repeat('a', 40)]);

        $this->get('/settings')->assertSee(str_repeat('a', 40));
        $this->actingAs($this->secondAthlete())->get('/settings')->assertDontSee(str_repeat('a', 40))->assertSee(url('/mcp'));
    }

    /** @return array<string, array{0: list<float>, 1: string}> three weekly average weights → advice */
    public static function fatLossWeeks(): array
    {
        return [
            'losing too fast acts at once' => [[71.0, 70.5, 69.3], 'up'],
            'slow for one week waits' => [[71.0, 70.5, 70.4], 'watch'],
            'slow for two weeks cuts calories' => [[71.0, 70.9, 70.8], 'down'],
            'on plan' => [[71.0, 70.5, 70.0], 'ok'],
        ];
    }

    /** @param list<float> $weeks */
    #[DataProvider('fatLossWeeks')]
    public function test_the_calorie_rule_follows_a_fat_loss_goal(array $weeks, string $status): void
    {
        $this->actingAs(User::factory()->goal(Goal::FatLoss)->create(['weekly_rate' => -0.5]));
        foreach ($weeks as $week => $weight) {
            foreach ([0, 1, 2] as $day) {
                DailyLog::create(['date' => now()->subWeeks(3 - $week)->addDays($day)->toDateString(), 'weight' => $weight]);
            }
        }

        $this->assertSame($status, app(StatsService::class)->calorieAdvice()['status']);
    }

    public function test_scans_read_a_loss_as_fat_versus_muscle(): void
    {
        $this->actingAs($this->secondAthlete());
        BodyScan::create(['date' => '2026-11-01', 'weight' => 70.0, 'fat_mass' => 22.0, 'ffm' => 48.0]);
        BodyScan::create(['date' => '2026-12-01', 'weight' => 67.0, 'fat_mass' => 19.6, 'ffm' => 47.4]);

        $this->get('/scans')->assertOk()->assertSee('Quality of loss')->assertSee('80% fat')->assertDontSee('Quality of gain');
    }

    public function test_a_female_athlete_targets_female_physique_tiers(): void
    {
        $server = TrainerServer::actingAs($this->secondAthlete());

        $server->tool(Tools\SetPhysiqueTarget::class, ['tier' => 'bikini'])->assertOk()->assertSee('"target_tier": "bikini"');
        $server->tool(Tools\SetPhysiqueTarget::class, ['tier' => 'mens_physique'])->assertHasErrors(["Unknown physique tier 'mens_physique'"]);
    }

    public function test_the_user_command_creates_an_athlete_with_a_generated_password(): void
    {
        $this->artisan('pt:user', ['email' => 'second@example.com', '--name' => 'Sam Second', '--sex' => 'female', '--goal' => 'fat_loss', '--generate' => true])
            ->expectsOutputToContain('Created athlete: Sam Second')->assertSuccessful();

        $athlete = User::where('email', 'second@example.com')->firstOrFail();
        $this->assertTrue($athlete->isFemale());
        $this->assertSame(Goal::FatLoss, $athlete->goalEnum());
        $this->assertFalse(Hash::check('password', $athlete->password));
        $this->assertSame(['front', 'side', 'back', 'front_flexed', 'side_flexed', 'back_flexed'], array_slice(array_keys(
            app(CurrentAthlete::class)->as($athlete, fn () => PhotoLabel::names('pose'))), 0, 6));
    }

    public function test_the_user_command_needs_a_name_and_password_for_a_new_athlete(): void
    {
        $this->artisan('pt:user', ['email' => 'second@example.com'])
            ->expectsOutputToContain('The name field is required.')
            ->expectsOutputToContain('A password is needed for a new athlete')
            ->assertFailed();
        $this->assertFalse(User::where('email', 'second@example.com')->exists());
    }
}
