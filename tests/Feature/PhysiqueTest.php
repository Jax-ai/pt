<?php

namespace Tests\Feature;

use App\Livewire\Physique as PhysiquePage;
use App\Mcp\Prompts\UpdateMuscleMap;
use App\Mcp\Servers\TrainerServer;
use App\Mcp\Tools;
use App\Models\MuscleMap;
use App\Models\PhotoAnalysis;
use App\Services\PhysiqueService;
use App\Support\Physique;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class PhysiqueTest extends PtTestCase
{
    public function test_page_renders_with_a_scan_estimate_before_any_rating(): void
    {
        $this->actingAs($this->user)->get('/physique')->assertOk()->assertSee('physiqueViewer', false)->assertSee('Target physique');

        $me = app(PhysiqueService::class)->current();
        $this->assertTrue($me['estimated']);
        $this->assertCount(count(Physique::MUSCLES), array_unique(array_keys($me['levels'])));
        $this->assertCount(1, array_unique($me['levels']));
    }

    public function test_manual_ratings_save_a_snapshot_and_unrated_muscles_carry_forward(): void
    {
        $this->actingAs($this->user);
        $payload = Livewire::test(PhysiquePage::class)->call('saveRatings', ['side_delts' => 4.5, 'chest' => 12])->effects['returns'][0];

        $this->assertSame('manual', MuscleMap::first()->source);
        $this->assertEquals(4.5, $payload['me']['levels']['side_delts']);
        $this->assertEquals(10, $payload['me']['levels']['chest'], 'levels are clamped to 1–10');

        app(PhysiqueService::class)->save([['muscle' => 'lats', 'level' => 6, 'notes' => 'Good width']]);
        $latest = app(PhysiqueService::class)->current();
        $this->assertEquals(6, $latest['levels']['lats']);
        $this->assertEquals(4.5, $latest['levels']['side_delts']);
        $this->assertSame(['lats'], $latest['rated']);
        $this->assertSame('Good width', $latest['notes']['lats']);
    }

    public function test_target_tier_is_saved_and_validated(): void
    {
        $this->actingAs($this->user);
        $this->assertSame(Physique::DEFAULT_TARGET, app(PhysiqueService::class)->target());

        Livewire::test(PhysiquePage::class)->call('setTarget', 'classic');
        $this->assertSame('classic', app(PhysiqueService::class)->target());

        $this->expectException(ValidationException::class);
        app(PhysiqueService::class)->setTarget('hulk');
    }

    public function test_claude_rates_muscles_over_mcp(): void
    {
        TrainerServer::tool(Tools\SaveMuscleMap::class, [
            'date' => '2026-12-01', 'summary' => 'Upper body ahead of legs.', 'target' => 'mens_physique',
            'muscles' => [['muscle' => 'side_delts', 'level' => 4.2, 'notes' => 'Narrow from the front'], ['muscle' => 'quads', 'level' => 5.5]],
        ])->assertOk()->assertSee('Side delts');

        $map = MuscleMap::first();
        $this->assertSame('claude', $map->source);
        $this->assertEquals(4.2, $map->levels()['side_delts']);

        TrainerServer::tool(Tools\GetMuscleMap::class)->assertOk()->assertSee('biggest_gaps')->assertSee('Narrow from the front');
        TrainerServer::tool(Tools\SaveMuscleMap::class, ['muscles' => [['muscle' => 'wings', 'level' => 5]]])->assertHasErrors(['Unknown muscle: wings']);
    }

    public function test_photo_analysis_with_muscles_updates_the_map(): void
    {
        TrainerServer::tool(Tools\SavePhotoAnalysis::class, [
            'date' => '2026-12-01', 'summary' => 'Lean, narrow shoulders.',
            'muscles' => [['muscle' => 'chest', 'level' => 4], ['muscle' => 'abs', 'level' => 6]],
        ])->assertOk();

        $map = MuscleMap::first();
        $this->assertSame(PhotoAnalysis::first()->id, $map->photo_analysis_id);
        $this->assertEqualsCanonicalizing(['chest', 'abs'], $map->rated);
    }

    public function test_claude_manages_target_history_and_snapshots_over_mcp(): void
    {
        TrainerServer::tool(Tools\SetPhysiqueTarget::class, ['tier' => 'classic'])->assertOk()->assertSee('overall_pct_of_target');
        $this->assertSame('classic', app(PhysiqueService::class)->target());
        TrainerServer::tool(Tools\SetPhysiqueTarget::class, ['tier' => 'hulk'])->assertHasErrors();

        $physique = app(PhysiqueService::class);
        $first = $physique->save(['side_delts' => 4, 'quads' => 5], ['date' => '2026-12-01']);
        $physique->save(['side_delts' => 4.8], ['date' => '2026-12-15']);
        $bad = $physique->save(['side_delts' => 9], ['date' => '2026-12-16']);

        $history = $physique->history();
        $this->assertCount(3, $history['snapshots']);
        $this->assertEquals(5.0, $history['change_since_first']['side_delts']);
        $this->assertArrayNotHasKey('quads', $history['change_since_first']);

        // A past snapshot, with history as it was then.
        TrainerServer::tool(Tools\GetMuscleMap::class, ['snapshot_id' => $first->id])->assertOk()->assertSee('"date": "2026-12-01"', false);
        TrainerServer::tool(Tools\GetMuscleMap::class, ['snapshot_id' => 999])->assertHasErrors(['No muscle map snapshot']);

        TrainerServer::tool(Tools\DeleteMuscleMap::class, ['id' => $bad->id])->assertOk()->assertSee('2026-12-15');
        $this->assertEquals(4.8, $physique->current()['levels']['side_delts']);
        $this->assertEquals(0.8, $physique->history()['change_since_previous']['side_delts']);

        TrainerServer::tool(Tools\GetOverview::class)->assertOk()->assertSee('muscle_map')->assertSee('Classic Physique');
        TrainerServer::prompt(UpdateMuscleMap::class)->assertOk()->assertSee('save_muscle_map');
    }

    public function test_array_arguments_sent_as_json_strings_are_accepted(): void
    {
        // The claude.ai client has sent array arguments as JSON strings.
        TrainerServer::tool(Tools\SaveMuscleMap::class, ['muscles' => json_encode([['muscle' => 'chest', 'level' => 4.5]])])->assertOk();
        $this->assertEquals(4.5, MuscleMap::latest('id')->first()->levels()['chest']);

        TrainerServer::tool(Tools\SavePhotoAnalysis::class, [
            'date' => '2026-12-01', 'summary' => 'Strings everywhere.',
            'regions' => json_encode([['region' => 'shoulders', 'score' => 5, 'notes' => 'Narrow']]),
            'muscles' => [json_encode(['muscle' => 'abs', 'level' => 6])],
        ])->assertOk();
        $this->assertSame('shoulders', PhotoAnalysis::first()->regions[0]['region']);
        $this->assertEquals(6, MuscleMap::latest('id')->first()->levels()['abs']);
    }

    public function test_a_bad_muscle_rating_saves_nothing(): void
    {
        TrainerServer::tool(Tools\SavePhotoAnalysis::class, ['date' => '2026-12-01', 'summary' => 'x', 'muscles' => [['muscle' => 'wings', 'level' => 5]]])
            ->assertHasErrors(['Unknown muscle: wings']);
        $this->assertSame(0, PhotoAnalysis::count());
    }

    public function test_comparison_against_a_tier(): void
    {
        $tier = Physique::tier('mens_physique')['levels'];
        $cmp = Physique::compare($tier, $tier);
        $this->assertSame(100, $cmp['side_delts']['size_pct']);
        $this->assertSame(100, $cmp['side_delts']['balance_pct']);

        $lagging = Physique::compare(['side_delts' => 3] + $tier, $tier);
        $this->assertLessThan(100, $lagging['side_delts']['size_pct']);
        $this->assertLessThan(100, $lagging['side_delts']['balance_pct']);
        $this->assertGreaterThan(4, Physique::levelFromFfmi(20.0));
    }
}
