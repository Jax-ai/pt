<?php

namespace App\Services;

use App\Models\DailyLog;
use App\Models\Exercise;
use App\Models\Gym;
use App\Models\StrengthTest;
use App\Models\StrengthTestEntry;
use App\Support\Format;
use App\Support\Strength;
use Illuminate\Support\Facades\DB;

class StrengthTestService
{
    public function __construct(private ProgramService $program) {}

    public function active(): ?StrengthTest
    {
        return StrengthTest::where('status', 'active')->latest('id')->first();
    }

    /** Whether the athlete's program uses a strength test (Claude sets the protocol with set_program). */
    public function hasProtocol(): bool
    {
        return $this->program->athlete()->strengthTestProtocol() !== [];
    }

    public function start(?int $gymId, ?float $bodyweight): StrengthTest
    {
        if ($t = $this->active()) {
            return $t;
        }
        abort_unless($this->hasProtocol(), 409, 'There is no strength test in your program yet.');
        $gymId = $gymId && Gym::whereKey($gymId)->exists() ? $gymId : null;

        return DB::transaction(function () use ($gymId, $bodyweight) {
            $today = $this->program->today()->toDateString();
            $test = StrengthTest::create(['date' => $today, 'gym_id' => $gymId, 'bodyweight' => $bodyweight, 'status' => 'active', 'started_at' => now()]);
            foreach ($this->program->athlete()->strengthTestProtocol() as $i => $row) {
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

    public function logAttempt(StrengthTestEntry $entry, float $weight, int $reps, float $rir, ?int $pain, ?string $machine, ?string $notes): array
    {
        $attemptNo = $entry->attempts()->count() + 1;
        if ($attemptNo > 2) {
            $attemptNo = 2;
            $entry->attempts()->where('attempt', 2)->delete();
        }
        $e1rm = $entry->is_amrap && $weight <= 0 ? null : Strength::e1rm(max($weight, 0.0001), $reps, $rir);
        $entry->attempts()->create(['attempt' => $attemptNo, 'weight' => $weight, 'reps' => $reps, 'rir' => $rir, 'pain' => $pain, 'e1rm' => $e1rm]);

        $best = $entry->attempts()->max('e1rm');
        $entry->update(['status' => 'done', 'best_e1rm' => $best, 'machine' => $machine ?: $entry->machine, 'notes' => $notes ?: $entry->notes]);

        $retest = false;
        $advice = null;
        if (! $entry->is_amrap && $entry->rep_max && $reps > $entry->rep_max + 3 && $attemptNo < 2) {
            $retest = true;
            $step = $entry->exercise->loadStep();
            $lo = max(Strength::roundNearest($weight * 1.05, $step), $entry->exercise->availableWeight($weight + $step));
            $hi = max(Strength::roundNearest($weight * 1.10, $step), $lo);
            $range = $lo === $hi ? Format::kg($lo) : Format::kg($lo).'–'.Format::kg($hi);
            $advice = "That was too light ({$reps} reps). Rest 3–4 min, then retest at {$range} kg.";
        }
        $athlete = $this->program->athlete();
        $stressed = $athlete->stressedJoints($entry->exercise);
        if ($pain !== null && $pain > $athlete->painLimit() && $stressed) {
            $joint = strtolower($athlete->painShortLabel() ?? 'joint');
            $advice = $entry->exercise->slug === 'hack-squat'
                ? 'Knee above '.$athlete->painLimit().'/10: stop the hack squat and note the depth where pain started. Leg press becomes your main quad lift.'
                : ucfirst($joint).' above '.$athlete->painLimit().'/10: stop this lift and note where the pain started. Skip it and ask Claude for a swap.';
        }

        $test = $entry->test;
        $next = null;
        if (! $retest) {
            $next = $test->entries()->where('status', 'pending')->orderBy('position')->first();
            $test->update(['current_entry_id' => $next?->id]);
        }
        $test->update(['rest_ends_at' => $retest || $next ? now()->addSeconds($retest ? 210 : $entry->rest_seconds) : null]);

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
        if (! $this->program->hasProgram()) {
            $test->update(['applied_at' => now()]);

            return 0;
        }
        $count = $this->program->generate($from, keepCoachWeights: false);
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
            $step = $e->exercise->loadStep();
            $rows[] = [
                'exercise' => $e->exercise->name,
                'e1rm' => $e->best_e1rm,
                'x5' => Strength::workingWeight($e->best_e1rm, 5, 2, $step),
                'x8' => Strength::workingWeight($e->best_e1rm, 8, 2, $step),
                'x10' => Strength::workingWeight($e->best_e1rm, 10, 2, $step),
                'x12' => Strength::workingWeight($e->best_e1rm, 12, 2, $step),
            ];
        }

        return $rows;
    }
}
