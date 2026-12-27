<?php

namespace App\Mcp\Tools;

use App\Models\PlannedExercise;
use App\Models\SessionExercise;
use App\Services\ExerciseResolver;
use App\Services\ProgressionService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('History of one exercise: every logged session\'s sets, best e1RM per session, the strength-test e1RM, and the app\'s double-progression suggestion for next time (next_planned.suggestion). The tracker uses next_planned.target_weight, so if the two differ and you agree with the suggestion, save it with set_target_weights.')]
#[IsReadOnly]
class GetExerciseHistory extends BaseTool
{
    protected string $name = 'get_exercise_history';

    public function schema(JsonSchema $schema): array
    {
        return [
            'exercise' => $schema->string()->description('Exercise slug or name')->required(),
            'limit' => $schema->integer()->description('Max sessions (default 12)'),
        ];
    }

    protected function run(Request $request): Response
    {
        $ex = ExerciseResolver::resolve($request->get('exercise'));
        $prog = app(ProgressionService::class);
        $rows = SessionExercise::where('exercise_id', $ex->id)->whereHas('sets')->with(['sets', 'session'])->orderByDesc('id')->limit((int) ($request->get('limit') ?? 12))->get();
        $next = PlannedExercise::where('exercise_id', $ex->id)->whereHas('workout', fn ($q) => $q->whereDate('date', '>=', $this->program()->today()->toDateString()))->with('workout.phase')->get()->sortBy('workout.date')->first();

        return $this->json([
            'exercise' => Presenter::exercise($ex),
            'test_e1rm' => $prog->testE1rm($ex),
            'e1rm_trend' => $prog->e1rmHistory($ex->id),
            'sessions' => $rows->map(fn ($se) => ['date' => $se->session->date->toDateString(), 'target' => $se->prescription().' @RIR '.$se->target_rir,
                'sets' => $se->sets->map(fn ($s) => ['kg' => $s->weight, 'reps' => $s->reps, 'rir' => $s->rir, 'failed' => $s->is_failure, 'e1rm' => $s->e1rm()])]),
            'next_planned' => $next ? ['date' => $next->workout->date->toDateString(), 'planned_exercise_id' => $next->id, 'prescription' => $next->prescription(), 'rir' => $next->target_rir, 'target_weight' => $next->target_weight,
                'suggestion' => $prog->suggest($ex, $next->rep_min, $next->rep_max, $next->target_rir, null, null, (bool) $next->workout->phase?->is_deload)] : null,
        ]);
    }
}
