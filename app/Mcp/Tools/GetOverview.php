<?php

namespace App\Mcp\Tools;

use App\Models\BodyScan;
use App\Models\CoachNote;
use App\Models\Gym;
use App\Models\PhotoAnalysis;
use App\Models\ProgressPhoto;
use App\Models\StrengthTest;
use App\Models\WorkoutSession;
use App\Services\PhysiqueService;
use App\Services\StatsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Start here. Snapshot of the athlete and the 100-day program: today\'s day/phase, today\'s and the next 6 days\' plans, weight trend and calorie advice, nutrition target, latest scan vs Day-100 targets, 3D muscle map vs target physique, recent sessions, strength board, warnings, gyms, and recent coach notes.')]
#[IsReadOnly]
class GetOverview extends BaseTool
{
    protected string $name = 'get_overview';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request): Response
    {
        $p = $this->program();
        $stats = app(StatsService::class);
        $today = $p->today();
        $status = $p->status();
        $week = [];
        for ($i = 0; $i < 7; $i++) {
            $w = $p->workoutFor($today->addDays($i));
            $week[] = $w ? ['date' => $w->date->toDateString(), 'weekday' => $w->date->format('D'), 'day' => $w->day_number, 'title' => $w->title, 'type' => $w->type, 'custom' => $w->is_custom] : ['date' => $today->addDays($i)->toDateString(), 'title' => null];
        }
        $n = $stats->nutritionToday();
        $scan = $stats->scanProgress();

        return $this->json([
            'today' => $today->toDateString(), 'weekday' => $today->format('l'),
            'program' => ['day' => $status['day'], 'of' => $status['total'], 'week' => $status['week'], 'phase' => $status['phase']?->only(['key', 'name', 'rir', 'focus', 'notes', 'start_day', 'end_day']), 'days_left' => $status['days_left'], 'start' => $p->start()->toDateString(), 'end' => $status['end_date']->toDateString()],
            'athlete' => config('pt.athlete'),
            'today_workout' => Presenter::workout($p->workoutFor($today)),
            'active_session' => ($a = WorkoutSession::active()) ? Presenter::session($a, true) : null,
            'next_7_days' => $week,
            'weight' => ['latest' => $stats->latestWeight()?->only(['date', 'weight']), 'target_today' => $stats->targetWeightOn($today), 'weekly' => $stats->weeklyWeights()->take(-6)->values(), 'calorie_advice' => $stats->calorieAdvice()],
            'nutrition_target' => $n?->only(['effective_from', 'calories', 'protein_min', 'protein_max', 'carbs', 'fat_min', 'fat_max', 'reason']),
            'body_composition' => ['latest_scan' => $scan['latest']?->only(['date', 'weight', 'body_fat_pct', 'fat_mass', 'smm', 'ffm', 'phase_angle', 'bmr']), 'vs_targets' => $scan['items']],
            'adherence' => $stats->adherence(),
            'recent_sessions' => WorkoutSession::where('status', 'completed')->orderByDesc('date')->limit(5)->get()->map(fn ($s) => ['id' => $s->id, 'date' => $s->date->toDateString(), 'title' => $s->title, 'summary' => $s->summary, 'difficulty' => $s->rating, 'notes' => $s->notes]),
            'strength' => $stats->strengthBoard()->take(12)->map(fn ($r) => ['exercise' => $r['exercise']->slug, 'best_e1rm' => round($r['best_e1rm'], 1), 'top_set' => $r['top_set'], 'change_4w' => $r['change_4w']]),
            'hard_sets_last_7_days' => $stats->setsPerMuscle(7),
            'warnings' => $stats->warnings(),
            'strength_test' => StrengthTest::orderByDesc('date')->first()?->only(['id', 'date', 'status']),
            'gyms' => Gym::orderByDesc('last_used_at')->get(['id', 'name', 'kind'])->map(fn ($g) => $g->only(['id', 'name', 'kind'])),
            'photos' => ['last_date' => ProgressPhoto::max('date'), 'count' => ProgressPhoto::count(), 'unsorted' => ProgressPhoto::whereNull('pose')->count(), 'last_analysis' => PhotoAnalysis::max('date')],
            'scans' => BodyScan::count(),
            'muscle_map' => app(PhysiqueService::class)->summary(),
            'coach_notes' => CoachNote::orderByDesc('date')->orderByDesc('id')->limit(3)->get(['id', 'date', 'type', 'title']),
        ]);
    }
}
