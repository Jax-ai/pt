<?php

namespace App\Mcp\Tools;

use App\Models\CoachNote;
use App\Models\Gym;
use App\Models\WorkoutSession;
use App\Services\ExerciseResolver;
use App\Services\ProgramService;
use App\Services\ProgressionService;
use App\Support\Format;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Create or replace the workout for one date (e.g. no gym today, hotel gym, travel, injury, re-ordered week). It replaces that day\'s plan in the app immediately and is protected from automatic regeneration. Exercises must be library slugs (see list_exercises; add missing ones with upsert_exercise). Use reps like "8-12", or seconds for timed holds, or minutes for cardio. The tracker is pre-filled with each exercise\'s weight and reps, so every loaded lift needs both (check get_exercise_history for a weight you are not sure of); never put them only in notes or technique. The answer shows what the tracker will start with (tracker_starts_at): check it. An exercise has one weight for all its sets: for a top set plus back-off sets, list the exercise twice.')]
class SetWorkout extends BaseTool
{
    protected string $name = 'set_workout';

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('YYYY-MM-DD, "today", "tomorrow" or "day N"')->required(),
            'title' => $schema->string()->description('e.g. "Hotel dumbbell upper"')->required(),
            'type' => $schema->string()->enum(['lift', 'recovery', 'pump', 'rest', 'custom'])->description('Default custom'),
            'focus' => $schema->string()->description('Short focus line'),
            'notes' => $schema->string()->description('Coaching notes shown at the top of the day (why it changed, warm-up, intent)'),
            'gym' => $schema->string()->description('Gym id or name this was built for'),
            'duration' => $schema->string()->description('e.g. "50 min"'),
            'exercises' => $schema->array()->items($schema->object([
                'exercise' => $schema->string()->description('Slug or name')->required(),
                'sets' => $schema->integer(),
                'reps' => $schema->string()->description('"8-12" or "10". The tracker pre-fills the top of the range'),
                'seconds' => $schema->integer()->description('Per set, for holds'),
                'minutes' => $schema->string()->description('For cardio, e.g. "20" or "30-40"'),
                'rir' => $schema->string()->description('e.g. "1-2"'),
                'weight' => $schema->number()->description('Target kg, pre-filled in the tracker (per dumbbell for dumbbell lifts). Required for every loaded lift; 0 = let the athlete find the weight. Barbells, dumbbells and kettlebells only exist in whole kilos (never 22.5); the app rounds them down. Cables and machines may use half kilos'),
                'rest_seconds' => $schema->integer(),
                'superset' => $schema->string()->description('Same letter = superset'),
                'technique' => $schema->string()->description('e.g. "Last set to failure", "Myo-reps on the last set". Not for weights or reps'),
                'notes' => $schema->string(),
            ]))->description('In order')->required(),
            'log_note' => $schema->boolean()->description('Also add a coach note explaining the change (default true)'),
        ];
    }

    protected function run(Request $request): Response
    {
        // get_workouts calls the weight target_weight, so accept that name back.
        $request->merge(['exercises' => collect((array) $request->get('exercises'))->map(fn ($e) => is_array($e) && isset($e['target_weight']) ? $e + ['weight' => $e['target_weight']] : $e)->all()]);
        $request->validate([
            'title' => 'required|string', 'exercises' => 'required|array|min:1', 'exercises.*.exercise' => 'required',
            'exercises.*.weight' => 'nullable|numeric|between:0,1000', 'exercises.*.reps' => ['nullable', 'regex:/^\d+(\s*[-–]\s*\d+)?$/u'],
        ], [
            'exercises.*.weight.numeric' => 'exercises.:index.weight must be a plain number of kg, e.g. 22 or 22.5 (one weight for all sets).',
            'exercises.*.reps.regex' => 'exercises.:index.reps must look like "8-12" or "10" (one target for all sets).',
        ]);
        $date = $this->date($request->get('date'));
        $this->requireWeightsAndReps($request->get('exercises'), (bool) $this->program()->phaseForDate($date)?->is_deload);
        $gym = null;
        if ($g = $request->get('gym')) {
            $gym = is_numeric($g) ? Gym::find($g) : Gym::where('name', 'like', "%{$g}%")->first();
        }
        $w = $this->program()->setCustomWorkout($date->toDateString(), [
            'title' => $request->get('title'), 'type' => $request->get('type') ?? 'custom', 'focus' => $request->get('focus'),
            'notes' => $request->get('notes'), 'gym_id' => $gym?->id, 'duration' => $request->get('duration'),
        ], $request->get('exercises'));

        if ($request->get('log_note', true) && $request->get('notes')) {
            CoachNote::create(['date' => $this->program()->today(), 'type' => 'program_change', 'title' => 'Changed '.$date->format('D j M').': '.$w->title, 'body' => $request->get('notes')]);
        }

        $requested = array_values($request->get('exercises'));
        $changes = $w->exercises->values()->map(fn ($pe, $i) => isset($requested[$i]['weight']) ? $this->weightChange($pe->exercise, (float) $requested[$i]['weight'], $pe->target_weight) : null)->filter()->values();
        $training = WorkoutSession::active()?->planned_workout_id === $w->id;

        return $this->json(['saved' => true, 'workout' => Presenter::workout($w, true)]
            + ($changes->isEmpty() ? [] : ['weights_changed' => $changes])
            + ($training ? ['warning' => 'The athlete has already started this day\'s workout, and that workout keeps its old exercises and weights. To use the new one they must discard it on the Train screen and start again.'] : []));
    }

    /**
     * Without these the tracker can only guess from the last workout, so nothing is saved until they are there.
     *
     * @param  array<int, array<string, mixed>>  $exercises
     */
    private function requireWeightsAndReps(array $exercises, bool $deload): void
    {
        $errors = [];
        foreach ($exercises as $e) {
            $ex = ExerciseResolver::resolve($e['exercise']);
            if ($ex->isTimed() || isset($e['seconds']) || isset($e['minutes'])) {
                continue;
            }
            [$repMin, $repMax] = ProgramService::parseRange($e['reps'] ?? null, $e['rep_min'] ?? null, $e['rep_max'] ?? null);
            if (! $repMin) {
                $errors[] = $ex->slug.' needs reps.';
            }
            if ($ex->isLoaded() && ! isset($e['weight'])) {
                $progression = app(ProgressionService::class);
                $last = $progression->lastPerformance($ex->id);
                $suggested = $progression->suggest($ex, $repMin, $repMax, $e['rir'] ?? null, null, null, $deload)['weight'];
                $errors[] = $ex->slug.' needs a weight'.($last ? ' (last time '.$last['text'].($suggested ? '; the progression rule says '.Format::kg($suggested).' kg' : '').')' : ' (never done before: estimate one, or give 0 to let the athlete find it)').'.';
            }
        }
        if ($errors) {
            throw ValidationException::withMessages(['exercises' => $errors]);
        }
    }
}
