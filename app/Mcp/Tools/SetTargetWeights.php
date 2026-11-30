<?php

namespace App\Mcp\Tools;

use App\Models\PlannedExercise;
use App\Services\ExerciseResolver;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Set the target weight for an exercise across a date range of planned workouts (e.g. after reviewing logs, or a new estimate). Deload days get 90% automatically unless deload_factor is 1.')]
class SetTargetWeights extends BaseTool
{
    protected string $name = 'set_target_weights';

    public function schema(JsonSchema $schema): array
    {
        return [
            'exercise' => $schema->string()->required(),
            'weight' => $schema->number()->description('kg (per dumbbell for dumbbell lifts)')->required(),
            'from' => $schema->string()->description('Default today'),
            'to' => $schema->string()->description('Default from + 6 days'),
            'deload_factor' => $schema->number()->description('Default 0.9'),
        ];
    }

    protected function run(Request $request): Response
    {
        $ex = ExerciseResolver::resolve($request->get('exercise'));
        $from = $this->date($request->get('from'));
        $to = $request->get('to') ? $this->date($request->get('to')) : $from->addDays(6);
        $factor = (float) ($request->get('deload_factor') ?? 0.9);
        $rows = PlannedExercise::where('exercise_id', $ex->id)->whereHas('workout', fn ($q) => $q->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString()))->with('workout.phase')->get();
        foreach ($rows as $pe) {
            $w = (float) $request->get('weight');
            $pe->update(['target_weight' => $pe->workout->phase?->is_deload ? floor($w * $factor / 2.5) * 2.5 : $w]);
        }

        return $this->json(['updated' => $rows->count(), 'dates' => $rows->map(fn ($r) => $r->workout->date->toDateString())->unique()->values()]);
    }
}
