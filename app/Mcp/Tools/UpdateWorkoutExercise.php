<?php

namespace App\Mcp\Tools;

use App\Models\PlannedExercise;
use App\Services\ExerciseResolver;
use App\Services\ProgramService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Tweak one exercise in a planned day (by planned_exercise_id from get_workouts): change sets, reps, RIR, target weight, rest, technique, notes, swap the exercise, move it, or delete it. Marks the day as custom so it survives regeneration.')]
class UpdateWorkoutExercise extends BaseTool
{
    protected string $name = 'update_workout_exercise';

    public function schema(JsonSchema $schema): array
    {
        return [
            'planned_exercise_id' => $schema->integer()->required(),
            'exercise' => $schema->string()->description('Swap to this slug'),
            'sets' => $schema->integer(), 'reps' => $schema->string()->description('"6-8"'), 'seconds' => $schema->integer(), 'minutes' => $schema->string(),
            'rir' => $schema->string(), 'weight' => $schema->number()->description('Target kg; 0 clears it'), 'rest_seconds' => $schema->integer(),
            'technique' => $schema->string(), 'notes' => $schema->string(), 'superset' => $schema->string(),
            'position' => $schema->integer()->description('New 1-based position'),
            'delete' => $schema->boolean(),
        ];
    }

    protected function run(Request $request): Response
    {
        $pe = PlannedExercise::with('workout')->findOrFail($request->get('planned_exercise_id'));
        $w = $pe->workout;
        if ($request->get('delete')) {
            $pe->delete();
        } else {
            $u = [];
            if ($request->get('exercise')) {
                $u['exercise_id'] = ExerciseResolver::resolve($request->get('exercise'))->id;
            }
            foreach (['sets' => 'sets', 'seconds' => 'seconds', 'rir' => 'target_rir', 'rest_seconds' => 'rest_seconds', 'technique' => 'technique', 'notes' => 'notes', 'superset' => 'superset'] as $in => $col) {
                if ($request->get($in) !== null) {
                    $u[$col] = $request->get($in);
                }
            }
            if ($request->get('reps')) {
                [$u['rep_min'], $u['rep_max']] = ProgramService::parseRange($request->get('reps'), null, null);
            }
            if ($request->get('minutes')) {
                [$u['minutes_min'], $u['minutes_max']] = ProgramService::parseRange($request->get('minutes'), null, null);
            }
            if ($request->get('weight') !== null) {
                $u['target_weight'] = (float) $request->get('weight') ?: null;
            }
            $pe->update($u);
            if ($pos = $request->get('position')) {
                $list = $w->exercises()->get()->reject(fn ($x) => $x->id === $pe->id)->values();
                $list->splice(max(0, $pos - 1), 0, [$pe]);
                $list->each(fn ($x, $i) => $x->update(['position' => $i + 1]));
            }
        }
        $w->update(['is_custom' => true, 'source' => $w->source === 'program' ? 'claude' : $w->source]);

        return $this->json(['saved' => true, 'workout' => Presenter::workout($w->fresh())]);
    }
}
