<?php

namespace App\Mcp\Tools;

use App\Models\PlannedExercise;
use App\Services\ExerciseResolver;
use App\Services\ProgressionService;
use App\Services\WorkoutService;
use App\Support\Strength;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Set the target weight for an exercise across a date range of planned workouts (e.g. after reviewing logs, or a new estimate). Deload days get 90% automatically unless deload_factor is 1. The tracker starts with this weight; it survives rebuilding the program as long as the exercise keeps its rep range (a new strength test or set_program replaces it).')]
class SetTargetWeights extends BaseTool
{
    protected string $name = 'set_target_weights';

    public function schema(JsonSchema $schema): array
    {
        return [
            'exercise' => $schema->string()->required(),
            'weight' => $schema->number()->description('kg (per dumbbell for dumbbell lifts). Barbells, dumbbells and kettlebells only exist in whole kilos (never 22.5); the app rounds them down')->required(),
            'from' => $schema->string()->description('Default today'),
            'to' => $schema->string()->description('Default from + 6 days'),
            'deload_factor' => $schema->number()->description('Default 0.9'),
        ];
    }

    protected function run(Request $request): Response
    {
        $request->validate(['weight' => 'required|numeric|between:0,1000', 'deload_factor' => 'nullable|numeric|between:0.1,1'], ['weight.numeric' => 'weight must be a plain number of kg, e.g. 22 or 22.5.']);
        $ex = ExerciseResolver::resolve($request->get('exercise'));
        $from = $this->date($request->get('from'));
        $to = $request->get('to') ? $this->date($request->get('to')) : $from->addDays(6);
        $factor = (float) ($request->get('deload_factor') ?? 0.9);
        $rows = PlannedExercise::where('exercise_id', $ex->id)->whereHas('workout', fn ($q) => $q->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString()))->with('workout.phase', 'exercise')->get();
        if ($rows->isEmpty()) {
            return Response::error("Nothing changed: {$ex->slug} is not planned between {$from->toDateString()} and {$to->toDateString()}. See get_workouts for the planned exercises.");
        }
        $w = app(ProgressionService::class)->plannableWeight($ex, (float) $request->get('weight'));
        $deloadWeight = $w === null || $factor === 1.0 ? $w : (Strength::roundDown($w * $factor, $ex->loadStep()) ?: $w);
        $trackerUpdated = false;
        foreach ($rows as $pe) {
            $pe->update(['target_weight' => $pe->workout->phase?->is_deload ? $deloadWeight : $w, 'is_coach_weight' => $w !== null]);
            $trackerUpdated = app(WorkoutService::class)->applyPlanChange($pe) || $trackerUpdated;
        }
        $change = $this->weightChange($ex, (float) $request->get('weight'), $w);

        return $this->json(['updated' => $rows->count(), 'weights' => $rows->mapWithKeys(fn ($r) => [$r->workout->date->toDateString() => $r->target_weight])]
            + ($change ? ['weights_changed' => [$change]] : [])
            + ($trackerUpdated ? ['running_workout_updated' => true] : []));
    }
}
