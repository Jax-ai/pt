<?php

namespace Tests\Feature;

use App\Livewire\StrengthTestPage;
use App\Models\PlannedExercise;
use App\Models\StrengthTest;
use App\Support\Strength;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

class StrengthTestFlowTest extends PtTestCase
{
    public function test_formula_matches_program_example(): void
    {
        // Bench 80 kg × 5 @ RIR 1 → e1RM 96; Phase-1 set of 6 at RIR 3 → 73.8 → 72.5 kg.
        $this->assertEquals(96.0, Strength::e1rm(80, 5, 1));
        $this->assertEquals(72.5, Strength::workingWeight(96, 6, 3));
    }

    public function test_strength_test_sets_program_weights(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-11-30 09:00', 'Africa/Johannesburg'));
        $this->actingAs($this->user);
        $c = Livewire::test(StrengthTestPage::class)->set('bodyweight', '73')->call('start');
        $test = StrengthTest::where('status', 'active')->first();
        $this->assertSame(13, $test->entries()->count());

        $hack = $test->entries()->orderBy('position')->first();
        $c->call('log', $hack->id, 100, 8, 1, 2, 'Hammer Strength', null);
        $this->assertEquals(130.0, $hack->fresh()->best_e1rm);

        $bench = $test->entries()->where('position', 2)->first();
        $c->call('log', $bench->id, 80, 5, 1, null, null, null);
        $this->assertEquals(96.0, $bench->fresh()->best_e1rm);

        // Too light: retest flagged, second attempt kept as best.
        $rdl = $test->entries()->where('position', 3)->first();
        $c->call('log', $rdl->id, 60, 15, 1, 0, null, null);
        $this->assertSame($rdl->id, $test->fresh()->current_entry_id, 'stays on the lift for a retest');
        $c->call('log', $rdl->id, 70, 10, 1, 0, null, null);
        $this->assertSame(2, $rdl->attempts()->count());

        $c->call('finish');
        $this->assertSame('completed', $test->fresh()->status);

        // Day 1 bench (Phase 1: 3 × 5–7 @ RIR 2–3) → 96 ÷ (1 + (6 + 3)/30) = 73.8 → 70 kg (barbells load in 5 kg steps).
        $pe = PlannedExercise::whereHas('workout', fn ($q) => $q->where('day_number', 1))->whereHas('exercise', fn ($q) => $q->where('slug', 'barbell-bench-press'))->first();
        $this->assertEquals(70, $pe->target_weight);
        // Incline press is derived at 80% of bench.
        $inc = PlannedExercise::whereHas('workout', fn ($q) => $q->where('day_number', 4))->whereHas('exercise', fn ($q) => $q->where('slug', 'incline-barbell-press'))->first();
        $this->assertNotNull($inc->target_weight);
        // Deload is 10% lighter.
        $deload = PlannedExercise::whereHas('workout', fn ($q) => $q->where('day_number', 22))->whereHas('exercise', fn ($q) => $q->where('slug', 'barbell-bench-press'))->first();
        $this->assertLessThan($pe->target_weight, $deload->target_weight);
    }

    public function test_no_rest_starts_after_the_last_lift_of_the_test(): void
    {
        $c = Livewire::test(StrengthTestPage::class)->call('start');
        $test = StrengthTest::where('status', 'active')->first();
        $entries = $test->entries()->get()->sortBy('position');
        [$first, $last] = [$entries->first(), $entries->last()];
        $test->entries()->whereNotIn('id', [$first->id, $last->id])->update(['status' => 'skipped']);

        $c->call('log', $first->id, 100, 8, 1, 0, null, null);
        $this->assertNotNull($test->fresh()->rest_ends_at);

        $c->call('log', $last->id, 30, 12, 1, 0, null, null);
        $this->assertNull($test->fresh()->rest_ends_at);
    }
}
