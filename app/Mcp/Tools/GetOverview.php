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
use App\Services\StrengthTestService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Start here. Snapshot of the signed-in athlete (profile: sex, age, goal, weight plan, limitations, coach brief) and their program: today\'s day/phase, today\'s and the next 6 days\' plans, weight trend and calorie advice, nutrition target, latest scan vs end-of-program targets, 3D muscle map vs target physique, recent sessions, strength board, warnings, gyms, and recent coach notes. If program is null, the athlete is new: see next_steps.')]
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
        $athlete = $p->athlete();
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
            'program' => $status['has_program'] ? ['day' => $status['day'], 'of' => $status['total'], 'week' => $status['week'], 'phase' => $status['phase']?->only(['key', 'name', 'rir', 'focus', 'notes', 'start_day', 'end_day']), 'days_left' => $status['days_left'], 'start' => $status['start_date']->toDateString(), 'end' => $status['end_date']->toDateString()] : null,
            'athlete' => $athlete->profileForCoach(),
            'next_steps' => $status['has_program'] ? null : [
                'This athlete has no program yet. Read get_body_scans (and get_scan_screenshots), list_progress_photos / get_progress_photos and get_gyms.',
                'Check the profile above (sex, age, height, goal, start/target weight, limitations). Fill gaps by asking, then save them with set_athlete_profile and set_limitations.',
                'Ask which gym(s) and how many days a week they can train, then build the program with set_program (phases, 7-day split, nutrition per phase, optional strength test).',
                'Set the body-composition targets for the end of the program (set_athlete_profile body_targets), rate the muscle map from photos (save_muscle_map), and explain the plan in a coach note.',
            ],
            'today_workout' => Presenter::workout($p->workoutFor($today), true),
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
            'strength_test' => app(StrengthTestService::class)->hasProtocol() ? (StrengthTest::orderByDesc('date')->first()?->only(['id', 'date', 'status']) ?? 'not done yet') : null,
            'gyms' => Gym::orderByDesc('last_used_at')->get(['id', 'name', 'kind'])->map(fn ($g) => $g->only(['id', 'name', 'kind'])),
            'photos' => ['last_date' => ProgressPhoto::max('date'), 'count' => ProgressPhoto::count(), 'unsorted' => ProgressPhoto::whereNull('pose')->count(), 'last_analysis' => PhotoAnalysis::max('date')],
            'scans' => BodyScan::count(),
            'muscle_map' => app(PhysiqueService::class)->summary(),
            'coach_notes' => CoachNote::orderByDesc('date')->orderByDesc('id')->limit(3)->get(['id', 'date', 'type', 'title']),
        ]);
    }
}
