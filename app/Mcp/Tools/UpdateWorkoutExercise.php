<?php

namespace App\Mcp\Tools;

use App\Models\PlannedExercise;
use App\Services\ExerciseResolver;
use App\Services\ProgramService;
use App\Services\ProgressionService;
use App\Services\WorkoutService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Tweak one exercise in a planned day (by planned_exercise_id from get_workouts): change sets, reps, RIR, target weight, rest, technique, notes, swap the exercise, move it, or delete it. Marks the day as custom so it survives regeneration. If the athlete is training that day right now and has not started the exercise, their tracker changes too.')]
class UpdateWorkoutExercise extends BaseTool
{
    protected string $name = 'update_workout_exercise';

    public function schema(JsonSchema $schema): array
    {
        return [
            'planned_exercise_id' => $schema->integer()->required(),
            'exercise' => $schema->string()->description('Swap to this slug. Give the new lift\'s weight too'),
            'sets' => $schema->integer(), 'reps' => $schema->string()->description('"6-8"'), 'seconds' => $schema->integer(), 'minutes' => $schema->string(),
            'rir' => $schema->string(), 'weight' => $schema->number()->description('Target kg, pre-filled in the tracker; 0 clears it. Barbells, dumbbells and kettlebells only exist in whole kilos (never 22.5); the app rounds them down'), 'rest_seconds' => $schema->integer(),
            'technique' => $schema->string(), 'notes' => $schema->string(), 'superset' => $schema->string(),
            'position' => $schema->integer()->description('New 1-based position'),
            'delete' => $schema->boolean(),
        ];
    }

    protected function run(Request $request): Response
    {
        if ($request->get('weight') === null && $request->get('target_weight') !== null) {
            $request->merge(['weight' => $request->get('target_weight')]); // the name get_workouts uses
        }
        $request->validate(['weight' => 'nullable|numeric|between:0,1000', 'reps' => ['nullable', 'regex:/^\d+(\s*[-–]\s*\d+)?$/u']], [
            'weight.numeric' => 'weight must be a plain number of kg, e.g. 22 or 22.5.', 'reps.regex' => 'reps must look like "8-12" or "10".',
        ]);
        $pe = PlannedExercise::with('workout', 'exercise')->findOrFail($request->get('planned_exercise_id'));
        $w = $pe->workout;
        $change = null;
        $trackerUpdated = false;
        if ($request->get('delete')) {
            $pe->delete();
        } else {
            $u = [];
            $ex = $pe->exercise;
            if ($request->get('exercise')) {
                $ex = ExerciseResolver::resolve($request->get('exercise'));
                $u['exercise_id'] = $ex->id;
                if ($ex->id !== $pe->exercise_id) {
                    if ($ex->isLoaded() && $request->get('weight') === null) {
                        return Response::error("Give a weight for {$ex->slug} too: the old exercise's weight does not carry over (0 = let the athlete find it).");
                    }
                    $u['target_weight'] = null;
                }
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
                $u['target_weight'] = app(ProgressionService::class)->plannableWeight($ex, (float) $request->get('weight'));
                $change = $this->weightChange($ex, (float) $request->get('weight'), $u['target_weight']);
            }
            $pe->update($u);
            $trackerUpdated = app(WorkoutService::class)->applyPlanChange($pe->fresh('exercise'));
            if ($pos = $request->get('position')) {
                $list = $w->exercises()->get()->reject(fn ($x) => $x->id === $pe->id)->values();
                $list->splice(max(0, $pos - 1), 0, [$pe]);
                $list->each(fn ($x, $i) => $x->update(['position' => $i + 1]));
            }
        }
        $w->update(['is_custom' => true, 'source' => $w->source === 'program' ? 'claude' : $w->source]);

        return $this->json(['saved' => true, 'workout' => Presenter::workout($w->fresh(), true)]
            + ($change ? ['weights_changed' => [$change]] : [])
            + ($trackerUpdated ? ['running_workout_updated' => true] : []));
    }
}
