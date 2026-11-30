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
        $start = $this->program->start();

        return DailyLog::whereNotNull('weight')->orderBy('date')->get()
            ->groupBy(function ($l) use ($start) {
                $d = (int) $start->diffInDays(CarbonImmutable::parse($l->date->toDateString()), false);

                return $d < 0 ? 0 : intdiv($d, 7) + 1;
            })
            ->map(fn ($g, $week) => ['week' => $week, 'avg' => round($g->avg('weight'), 2), 'n' => $g->count(),
                'from' => $g->first()->date->toDateString(), 'to' => $g->last()->date->toDateString()])
            ->values();
    }

    /**
     * Calorie advice: weekly average change. Under +0.2 kg for 2 weeks running → +150 kcal;
     * +0.2 to +0.4 → on track; over +0.5 → −150 kcal.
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

        if ($change > 0.5) {
            return ['status' => 'down', 'change' => $change, 'message' => 'Gaining faster than planned (over +0.5 kg/week). Take away 150 kcal.'];
        }
        if ($change < 0.2 && $prevChange !== null && $prevChange < 0.2) {
            return ['status' => 'up', 'change' => $change, 'message' => 'Under +0.2 kg for 2 weeks running. Add 150 kcal (about 35 g carbs).'];
        }
        if ($change < 0.2) {
            return ['status' => 'watch', 'change' => $change, 'message' => 'Below +0.2 kg this week. If next week is also low, add 150 kcal.'];
        }

        return ['status' => 'ok', 'change' => $change, 'message' => 'On track (+0.2 to +0.5 kg/week). No change.'];
    }

    /** Planned trajectory: start weight + 0.3 kg/week from Day 1. */
    public function targetWeightOn(CarbonImmutable $date): float
    {
        $weeks = max(0, $this->program->start()->diffInDays($date, false) / 7);

        return round(min(config('pt.athlete.target_weight_max'), config('pt.athlete.start_weight') + $weeks * config('pt.athlete.weekly_gain_target')), 2);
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
                'top_set' => $top ? \App\Support\Format::kg($top->weight).' × '.$top->reps : null, 'sessions' => $g->pluck('session_date')->unique()->count(),
            ];
        })->filter(fn ($r) => $r['exercise'])->sortByDesc('sessions')->values();
    }

    public function scanProgress(): array
    {
        $first = BodyScan::orderBy('date')->first();
        $latest = BodyScan::orderByDesc('date')->first();
        $targets = config('pt.targets');
        $items = [];
        foreach ($targets as $key => $t) {
            $now = $key === 'ecw_tbw' ? $latest?->ecwTbw() : $latest?->{$key};
            $start = $key === 'ecw_tbw' ? $first?->ecwTbw() : $first?->{$key};
            if ($key === 'weight') {
                $now = $this->latestWeight()?->weight ?? $now;
            }
            $goal = $t['max'] && $t['min'] ? ($t['min'] + $t['max']) / 2 : ($t['min'] ?? $t['max']);
            $progress = null;
            if ($start !== null && $now !== null && $goal !== null && abs($goal - $start) > 0.0001) {
                $progress = max(0, min(1, ($now - $start) / ($goal - $start)));
            }
            $items[$key] = ['label' => $t['label'], 'unit' => $t['unit'], 'start' => $start ?? $t['now'], 'now' => $now, 'min' => $t['min'], 'max' => $t['max'], 'progress' => $progress];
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
        $m = Measurement::whereNotNull('waist')->orderByDesc('date')->get();
        if ($m->count() >= 2) {
            $latest = $m->first();
            $old = $m->first(fn ($x) => $x->date->lte($latest->date->copy()->subDays(26)));
            if ($old && $latest->waist - $old->waist > 2) {
                $out[] = ['level' => 'warn', 'text' => 'Waist up more than 2 cm over 4 weeks → cut 150 kcal.'];
            }
        }
        $sleep = DailyLog::whereNotNull('sleep_hours')->orderByDesc('date')->limit(4)->pluck('sleep_hours');
        if ($sleep->count() >= 3 && $sleep->filter(fn ($h) => $h < 6)->count() >= 3) {
            $out[] = ['level' => 'warn', 'text' => 'Sleep under 6 h for several nights → drop 1 set per exercise until sleep recovers.'];
        }
        $knee = DailyLog::whereNotNull('knee_pain')->orderByDesc('date')->first();
        if ($knee && $knee->knee_pain > 3 && $knee->date->gte(now()->subDays(2))) {
            $out[] = ['level' => 'warn', 'text' => 'Knee above 3/10 → swap the exercise this week (see knee guidelines). See a physio if it swells, locks or gives way.'];
        }

        return $out;
    }
}
