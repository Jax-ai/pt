<?php

namespace App\Mcp\Tools;

use App\Models\DailyLog;
use App\Models\SessionExercise;
use App\Models\SetLog;
use App\Models\WorkoutSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Everything the athlete reported that should change the plan: exercise swaps (what for what, why, at which gym), skips, failed sets below the rep range, joint pain (for the athlete\'s limitations), per-exercise notes, session notes/difficulty, sleep under 6 h. Use before re-planning.')]
#[IsReadOnly]
class GetFeedback extends BaseTool
{
    protected string $name = 'get_feedback';

    public function schema(JsonSchema $schema): array
    {
        return ['days' => $schema->integer()->description('Look-back window in days (default 14)')];
    }

    protected function run(Request $request): Response
    {
        $since = $this->program()->today()->subDays((int) ($request->get('days') ?? 14))->toDateString();
        $ses = SessionExercise::with(['exercise', 'replacedExercise', 'session.gym'])
            ->whereHas('session', fn ($q) => $q->where('status', '!=', 'abandoned')->whereDate('date', '>=', $since))->get();

        $failed = SetLog::with('sessionExercise.exercise', 'sessionExercise.session')
            ->whereHas('sessionExercise.session', fn ($q) => $q->whereDate('date', '>=', $since))
            ->get()->filter(fn ($s) => $s->reps !== null && $s->sessionExercise->rep_min && $s->reps < $s->sessionExercise->rep_min);

        return $this->json([
            'swaps' => $ses->whereNotNull('replaced_exercise_id')->map(fn ($se) => ['date' => $se->session->date->toDateString(), 'gym' => $se->session->gym?->name,
                'planned' => $se->replacedExercise?->slug, 'did' => $se->exercise->slug, 'reason' => $se->replacement_reason, 'notes' => $se->replacement_notes])->values(),
            'skips' => $ses->where('status', 'skipped')->map(fn ($se) => ['date' => $se->session->date->toDateString(), 'gym' => $se->session->gym?->name, 'exercise' => $se->exercise->slug, 'reason' => $se->skip_reason, 'notes' => $se->feedback])->values(),
            'exercise_notes' => $ses->whereNotNull('feedback')->where('status', '!=', 'skipped')->map(fn ($se) => ['date' => $se->session->date->toDateString(), 'exercise' => $se->exercise->slug, 'note' => $se->feedback])->values(),
            'joint_pain' => $ses->where('pain', '>', 0)->map(fn ($se) => ['date' => $se->session->date->toDateString(), 'exercise' => $se->exercise->slug, 'pain' => $se->pain])->values(),
            'failed_below_range' => $failed->map(fn ($s) => ['date' => $s->sessionExercise->session->date->toDateString(), 'exercise' => $s->sessionExercise->exercise->slug, 'set' => $s->set_number, 'kg' => $s->weight, 'reps' => $s->reps, 'target_min' => $s->sessionExercise->rep_min])->values(),
            'sessions' => WorkoutSession::where('status', 'completed')->whereDate('date', '>=', $since)->orderBy('date')->get()
                ->map(fn ($s) => ['date' => $s->date->toDateString(), 'title' => $s->title, 'difficulty' => $s->rating, 'energy' => $s->energy, 'pain' => $s->pain, 'notes' => $s->notes, 'duration_min' => $s->durationMinutes()])->values(),
            'daily' => DailyLog::whereDate('date', '>=', $since)->orderBy('date')->get(['date', 'weight', 'sleep_hours', 'energy', 'soreness', 'pain', 'period', 'notes'])
                ->map(fn ($d) => array_filter($d->toArray() + ['date' => $d->date->toDateString()], fn ($v) => $v !== null)),
        ]);
    }
}
