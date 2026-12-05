<?php

namespace App\Services;

use App\Models\BodyScan;
use App\Models\DailyLog;
use App\Models\Exercise;
use App\Models\Measurement;
use App\Models\NutritionTarget;
use App\Models\PlannedWorkout;
use App\Models\SetLog;
use App\Models\WorkoutSession;
use App\Support\CurrentAthlete;
use App\Support\Format;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

class StatsService
{
    public function __construct(private ProgramService $program) {}

    /** Daily weights with a 7-day rolling average. */
    public function weightSeries(?CarbonImmutable $from = null): Collection
    {
        $logs = DailyLog::whereNotNull('weight')->when($from, fn ($q) => $q->whereDate('date', '>=', $from->toDateString()))
            ->orderBy('date')->get(['date', 'weight']);

        return $logs->map(function ($log) use ($logs) {
            $window = $logs->filter(fn ($l) => $l->date->lte($log->date) && $l->date->gt($log->date->copy()->subDays(7)));

            return ['date' => $log->date->toDateString(), 'weight' => $log->weight, 'avg7' => round($window->avg('weight'), 2)];
        })->values();
    }

    /** Weekly averages (program weeks run Tue–Mon) and the calorie rule from the plan. */
    public function weeklyWeights(): Collection
    {
        $logs = DailyLog::whereNotNull('weight')->orderBy('date')->get();
        // Program weeks; before there is a program, weeks count from the first weigh-in.
        $start = $this->program->hasProgram() || $logs->isEmpty() ? $this->program->start() : CarbonImmutable::parse($logs->first()->date->toDateString());

        return $logs
            ->groupBy(function ($l) use ($start) {
                $d = (int) $start->diffInDays(CarbonImmutable::parse($l->date->toDateString()), false);

                return $d < 0 ? 0 : intdiv($d, 7) + 1;
            })
            ->map(fn ($g, $week) => ['week' => $week, 'avg' => round($g->avg('weight'), 2), 'n' => $g->count(),
                'from' => $g->first()->date->toDateString(), 'to' => $g->last()->date->toDateString()])
            ->values();
    }

    /**
     * The weekly calorie rule, by goal. Compares the last two weekly average weights with the planned weekly change:
     * the risky side (gaining too fast on a bulk, losing too fast on a cut) acts at once; the slow side waits for two
     * weeks running, so one week of water (or a period) doesn't move calories.
     */
    public function calorieAdvice(): array
    {
        $w = $this->weeklyWeights()->filter(fn ($x) => $x['n'] >= 3)->values();
        if ($w->count() < 2) {
            return ['status' => 'collect', 'change' => null, 'message' => 'Weigh in daily. Advice starts after two weeks with 3+ weigh-ins each.'];
        }
        $last = $w[$w->count() - 1];
        $prev = $w[$w->count() - 2];
        $change = round($last['avg'] - $prev['avg'], 2);
        $prevChange = $w->count() >= 3 ? round($prev['avg'] - $w[$w->count() - 3]['avg'], 2) : null;
        [$low, $high] = $this->weeklyBand();
        $band = Format::signed($low, 1).' to '.Format::signed($high, 1).' kg/week';
        $cycle = app(CurrentAthlete::class)->user()?->isFemale() ? ' Water shifts around your period can hide a week\'s change – the two-week rule allows for it.' : '';

        return match ($this->program->athlete()->goalEnum()->direction()) {
            1 => match (true) {
                $change > $high => ['status' => 'down', 'change' => $change, 'message' => 'Gaining faster than planned (over '.Format::signed($high, 1).' kg/week). Take away 150 kcal.'],
                $change < $low && $prevChange !== null && $prevChange < $low => ['status' => 'up', 'change' => $change, 'message' => 'Under '.Format::signed($low, 1).' kg for 2 weeks running. Add 150 kcal (about 35 g carbs).'],
                $change < $low => ['status' => 'watch', 'change' => $change, 'message' => 'Below '.Format::signed($low, 1).' kg this week. If next week is also low, add 150 kcal.'],
                default => ['status' => 'ok', 'change' => $change, 'message' => "On track ({$band}). No change."],
            },
            -1 => match (true) {
                $change < $low => ['status' => 'up', 'change' => $change, 'message' => 'Losing faster than planned (more than '.Format::kg(abs($low)).' kg/week), which costs muscle. Add 150 kcal, mostly carbs around training.'],
                $change > $high && $prevChange !== null && $prevChange > $high => ['status' => 'down', 'change' => $change, 'message' => 'Losing less than '.Format::kg(abs($high)).' kg/week for 2 weeks running. Take away 150 kcal (or add 2,000 steps a day).'.$cycle],
                $change > $high => ['status' => 'watch', 'change' => $change, 'message' => 'Slower than planned this week. If next week is also slow, take away 150 kcal.'.$cycle],
                default => ['status' => 'ok', 'change' => $change, 'message' => "On track ({$band}). No change."],
            },
            default => match (true) {
                $change > $high && $prevChange !== null && $prevChange > $high => ['status' => 'down', 'change' => $change, 'message' => 'Weight drifting up for 2 weeks running. Take away 150 kcal.'],
                $change < $low && $prevChange !== null && $prevChange < $low => ['status' => 'up', 'change' => $change, 'message' => 'Weight drifting down for 2 weeks running. Add 150 kcal.'],
                $change > $high || $change < $low => ['status' => 'watch', 'change' => $change, 'message' => 'Moved more than planned this week. If it continues next week, adjust by 150 kcal.'.$cycle],
                default => ['status' => 'ok', 'change' => $change, 'message' => "Holding steady ({$band}). No change."],
            },
        };
    }

    /** The weekly calorie rule for the athlete's goal, in words (for Claude). */
    public function calorieRule(): string
    {
        [$low, $high] = $this->weeklyBand();
        $band = Format::signed($low, 1).' to '.Format::signed($high, 1).' kg/week';

        return match ($this->program->athlete()->goalEnum()->direction()) {
            1 => "Weekly, compare the 7-day average weight with the week before. Target band {$band}. Above it → −150 kcal at once; below it two weeks running → +150 kcal (about 35 g carbs); otherwise no change.",
            -1 => "Weekly, compare the 7-day average weight with the week before. Target band {$band}. Losing faster than the band → +150 kcal at once (protects muscle); slower than the band two weeks running → −150 kcal or +2,000 steps/day; otherwise no change. Keep protein high (about 1.8–2.2 g/kg) throughout.",
            default => "Weekly, compare the 7-day average weight with the week before. Hold within {$band}. Drifting outside it two weeks running → adjust by 150 kcal; otherwise no change.",
        };
    }

    /**
     * Acceptable weekly change around the plan: [low, high] in kg/week. Bulk +0.3 → +0.2 to +0.5; cut −0.5 → −0.8 to −0.3.
     *
     * @return array{0: float, 1: float}
     */
    public function weeklyBand(): array
    {
        $athlete = $this->program->athlete();
        $rate = $athlete->weeklyRate();

        return match ($athlete->goalEnum()->direction()) {
            1 => [round($rate - 0.1, 2), round($rate + 0.2, 2)],
            -1 => [round($rate - 0.3, 2), round($rate + 0.2, 2)],
            default => [round($rate - 0.25, 2), round($rate + 0.25, 2)],
        };
    }

    /** Planned trajectory: start weight plus the planned weekly change from Day 1, stopping at the target. */
    public function targetWeightOn(CarbonImmutable $date): ?float
    {
        $athlete = $this->program->athlete();
        $start = $athlete->start_weight;
        if ($start === null) {
            return null;
        }
        $weeks = max(0, $this->program->start()->diffInDays($date, false) / 7);
        $planned = $start + $weeks * $athlete->weeklyRate();
        $planned = match (true) {
            $athlete->weeklyRate() > 0 && $athlete->target_weight_max !== null => min($athlete->target_weight_max, $planned),
            $athlete->weeklyRate() < 0 && $athlete->target_weight_min !== null => max($athlete->target_weight_min, $planned),
            default => $planned,
        };

        return round($planned, 2);
    }

    public function latestWeight(): ?DailyLog
    {
        return DailyLog::whereNotNull('weight')->orderByDesc('date')->first();
    }

    public function adherence(): array
    {
        $today = $this->program->today();
        $planned = PlannedWorkout::whereDate('date', '<', $today->toDateString())->whereDate('date', '>=', $this->program->start()->toDateString())
            ->whereIn('type', ['lift', 'pump', 'recovery', 'custom'])->get(['id', 'date']);
        $done = WorkoutSession::where('status', 'completed')->pluck('date')->map(fn ($d) => $d->toDateString())->unique();
        $hit = $planned->filter(fn ($p) => $done->contains($p->date->toDateString()))->count();

        // Streak of consecutive days with a completed session (gym every day).
        $streak = 0;
        $d = $done->contains($today->toDateString()) ? $today : $today->subDay();
        while ($done->contains($d->toDateString())) {
            $streak++;
            $d = $d->subDay();
        }

        return ['planned' => $planned->count(), 'completed' => $hit, 'rate' => $planned->count() ? round($hit / $planned->count() * 100) : null,
            'sessions_total' => WorkoutSession::where('status', 'completed')->count(), 'streak' => $streak];
    }

    /** Hard sets per primary muscle over the last N days. */
    public function setsPerMuscle(int $days = 7): Collection
    {
        $from = now()->subDays($days);
        $sets = SetLog::whereNotNull('completed_at')->where('set_logs.completed_at', '>=', $from)
            ->with('sessionExercise.exercise')->get();
        $out = [];
        foreach ($sets as $s) {
            $ex = $s->sessionExercise?->exercise;
            if (! $ex || $ex->category !== 'strength') {
                continue;
            }
            foreach ($ex->primary_muscles ?? [] as $m) {
                $out[$m] = ($out[$m] ?? 0) + 1;
            }
        }
        arsort($out);

        return collect($out);
    }

    /** Best e1RM per exercise (all time) and the change over the last 4 weeks. */
    public function strengthBoard(): Collection
    {
        $rows = SetLog::query()
            ->join('session_exercises', 'session_exercises.id', '=', 'set_logs.session_exercise_id')
            ->join('workout_sessions', 'workout_sessions.id', '=', 'session_exercises.workout_session_id')
            ->where('workout_sessions.status', '!=', 'abandoned')
            ->whereNotNull('set_logs.weight')->whereNotNull('set_logs.reps')->whereNotNull('set_logs.completed_at')
            ->get(['set_logs.*', 'session_exercises.exercise_id', 'workout_sessions.date as session_date']);
        $cut = now()->subDays(28)->toDateString();
        $exercises = Exercise::whereIn('id', $rows->pluck('exercise_id')->unique())->get()->keyBy('id');

        return $rows->groupBy('exercise_id')->map(function ($g, $id) use ($cut, $exercises) {
            $best = $g->map(fn ($s) => $s->e1rm())->max();
            $old = $g->filter(fn ($s) => substr((string) $s->session_date, 0, 10) < $cut)->map(fn ($s) => $s->e1rm())->max();
            $first = $g->sortBy('session_date')->groupBy(fn ($s) => substr((string) $s->session_date, 0, 10))->first()?->map(fn ($s) => $s->e1rm())->max();
            $top = $g->sortByDesc(fn ($s) => $s->e1rm())->first();

            return [
                'exercise' => $exercises[$id] ?? null, 'best_e1rm' => $best, 'first_e1rm' => $first,
                'change_4w' => $old ? round($best - $old, 1) : null, 'change_total' => $first ? round($best - $first, 1) : null,
                'top_set' => $top ? Format::kg($top->weight).' × '.$top->reps : null, 'sessions' => $g->pluck('session_date')->unique()->count(),
            ];
        })->filter(fn ($r) => $r['exercise'])->sortByDesc('sessions')->values();
    }

    public function scanProgress(): array
    {
        $first = BodyScan::orderBy('date')->first();
        $latest = BodyScan::orderByDesc('date')->first();
        $targets = $this->program->athlete()->bodyTargets();
        $items = [];
        foreach ($targets as $key => $t) {
            $now = $key === 'ecw_tbw' ? $latest?->ecwTbw() : ($latest && array_key_exists($key, BodyScan::FIELDS) ? $latest->{$key} : null);
            $start = $key === 'ecw_tbw' ? $first?->ecwTbw() : ($first && array_key_exists($key, BodyScan::FIELDS) ? $first->{$key} : null);
            if ($key === 'weight') {
                $now = $this->latestWeight()?->weight ?? $now;
            }
            $goal = $t['max'] && $t['min'] ? ($t['min'] + $t['max']) / 2 : ($t['min'] ?? $t['max']);
            $progress = null;
            if ($start !== null && $now !== null && $goal !== null && abs($goal - $start) > 0.0001) {
                $progress = max(0, min(1, ($now - $start) / ($goal - $start)));
            }
            $items[$key] = ['label' => $t['label'], 'unit' => $t['unit'], 'start' => $start ?? $t['now'] ?? null, 'now' => $now, 'min' => $t['min'], 'max' => $t['max'], 'progress' => $progress];
        }

        return ['first' => $first, 'latest' => $latest, 'items' => $items];
    }

    public function nutritionToday(): ?NutritionTarget
    {
        return NutritionTarget::forDate($this->program->today()->toDateString());
    }

    public function latestMeasurement(): ?Measurement
    {
        return Measurement::orderByDesc('date')->first();
    }

    /** The program's warning signs, checked against the data. */
    public function warnings(): array
    {
        $out = [];
        $athlete = $this->program->athlete();
        $m = Measurement::whereNotNull('waist')->orderByDesc('date')->get();
        if ($m->count() >= 2) {
            $latest = $m->first();
            $old = $m->first(fn ($x) => $x->date->lte($latest->date->copy()->subDays(26)));
            if ($old && $latest->waist - $old->waist > 2) {
                $out[] = ['level' => 'warn', 'text' => $athlete->goalEnum()->direction() > 0
                    ? 'Waist up more than 2 cm over 4 weeks → cut 150 kcal.'
                    : 'Waist up more than 2 cm over 4 weeks – check calories, steps and sleep, and re-measure at the same time of day.'];
            }
        }
        $sleep = DailyLog::whereNotNull('sleep_hours')->orderByDesc('date')->limit(4)->pluck('sleep_hours');
        if ($sleep->count() >= 3 && $sleep->filter(fn ($h) => $h < 6)->count() >= 3) {
            $out[] = ['level' => 'warn', 'text' => 'Sleep under 6 h for several nights → drop 1 set per exercise until sleep recovers.'];
        }
        $pain = DailyLog::whereNotNull('pain')->orderByDesc('date')->first();
        $limit = $athlete->painLimit();
        if ($athlete->painLabel() && $pain && $pain->pain > $limit && $pain->date->gte(now()->subDays(2))) {
            $out[] = ['level' => 'warn', 'text' => $athlete->painLabel().' above '.$limit.'/10 → swap the exercises that load it this week. See a physio if it swells, locks, gives way or keeps getting worse.'];
        }

        return $out;
    }
}
