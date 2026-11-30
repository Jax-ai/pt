<?php

namespace App\Services;

use App\Models\DailyLog;
use App\Models\Exercise;
use App\Models\StrengthTest;
use App\Models\StrengthTestEntry;
use App\Support\Strength;
use Illuminate\Support\Facades\DB;

class StrengthTestService
{
    public function __construct(private ProgramService $program) {}

    public function active(): ?StrengthTest
    {
        return StrengthTest::where('status', 'active')->latest('id')->first();
    }

    public function start(?int $gymId, ?float $bodyweight): StrengthTest
    {
        if ($t = $this->active()) {
            return $t;
        }

        return DB::transaction(function () use ($gymId, $bodyweight) {
            $today = $this->program->today()->toDateString();
            $test = StrengthTest::create(['date' => $today, 'gym_id' => $gymId, 'bodyweight' => $bodyweight, 'status' => 'active', 'started_at' => now()]);
            foreach (config('pt.strength_test') as $i => $row) {
                $ex = Exercise::where('slug', $row['slug'])->firstOrFail();
                [$min, $max] = ($row['amrap'] ?? false) ? [null, null] : array_map('intval', explode('-', $row['reps']));
                $test->entries()->create([
                    'exercise_id' => $ex->id, 'position' => $i + 1, 'target_reps' => $row['reps'], 'rep_min' => $min, 'rep_max' => $max,
                    'is_amrap' => $row['amrap'] ?? false, 'rest_seconds' => $row['rest'], 'note' => $row['note'] ?? null,
                ]);
            }
            $test->update(['current_entry_id' => $test->entries()->orderBy('position')->value('id')]);
            if ($bodyweight) {
                DailyLog::updateOrCreate(['date' => $today], ['weight' => $bodyweight]);
            }

            return $test->fresh();
        });
    }

    public function logAttempt(StrengthTestEntry $entry, float $weight, int $reps, float $rir, ?int $kneePain, ?string $machine, ?string $notes): array
    {
        $attemptNo = $entry->attempts()->count() + 1;
        if ($attemptNo > 2) {
            $attemptNo = 2;
            $entry->attempts()->where('attempt', 2)->delete();
        }
        $e1rm = $entry->is_amrap && $weight <= 0 ? null : Strength::e1rm(max($weight, 0.0001), $reps, $rir);
        $entry->attempts()->create(['attempt' => $attemptNo, 'weight' => $weight, 'reps' => $reps, 'rir' => $rir, 'knee_pain' => $kneePain, 'e1rm' => $e1rm]);

        $best = $entry->attempts()->max('e1rm');
        $entry->update(['status' => 'done', 'best_e1rm' => $best, 'machine' => $machine ?: $entry->machine, 'notes' => $notes ?: $entry->notes]);

        $retest = false;
        $advice = null;
        if (! $entry->is_amrap && $entry->rep_max && $reps > $entry->rep_max + 3 && $attemptNo < 2) {
            $retest = true;
            $lo = Strength::roundNearest($weight * 1.05);
            $hi = Strength::roundNearest($weight * 1.10);
            $advice = "That was too light ({$reps} reps). Rest 3–4 min, then retest at {$lo}–{$hi} kg.";
        }
        $hackPain = $entry->exercise->slug === 'hack-squat' && $kneePain !== null && $kneePain > 3;
        if ($hackPain) {
            $advice = 'Knee above 3/10: stop the hack squat and note the depth where pain started. Leg press becomes your main quad lift.';
        }

        $test = $entry->test;
        if (! $retest) {
            $next = $test->entries()->where('status', 'pending')->orderBy('position')->first();
            $test->update(['current_entry_id' => $next?->id]);
        }
        $test->update(['rest_ends_at' => now()->addSeconds($retest ? 210 : $entry->rest_seconds)]);

        return ['e1rm' => $e1rm, 'retest' => $retest, 'advice' => $advice];
    }

    public function finish(StrengthTest $test, ?string $notes = null, bool $apply = true): StrengthTest
    {
        $test->update(['status' => 'completed', 'finished_at' => now(), 'rest_ends_at' => null, 'notes' => $notes ?? $test->notes]);
        if ($apply) {
            $this->apply($test);
        }

        return $test->fresh();
    }

    /** Push the new e1RMs into every upcoming (non-custom, untrained) planned workout. */
    public function apply(StrengthTest $test): int
    {
        $from = max(1, $this->program->dayNumber($this->program->today()));
        $count = $this->program->generate($from);
        $test->update(['applied_at' => now()]);

        return $count;
    }

    /** Working-weight table for a finished test: phase 1 (RIR 3) and phase 2 (RIR 2) at the program's rep targets. */
    public function workingWeights(StrengthTest $test): array
    {
        $rows = [];
        foreach ($test->entries()->with('exercise', 'attempts')->get() as $e) {
            if (! $e->best_e1rm) {
                continue;
            }
            $rows[] = [
                'exercise' => $e->exercise->name,
                'e1rm' => $e->best_e1rm,
                'x5' => Strength::workingWeight($e->best_e1rm, 5, 2),
                'x8' => Strength::workingWeight($e->best_e1rm, 8, 2),
                'x10' => Strength::workingWeight($e->best_e1rm, 10, 2),
                'x12' => Strength::workingWeight($e->best_e1rm, 12, 2),
            ];
        }

        return $rows;
    }
}
