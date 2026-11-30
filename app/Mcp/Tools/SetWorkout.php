<?php

namespace App\Mcp\Tools;

use App\Models\CoachNote;
use App\Models\Gym;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Create or replace the workout for one date (e.g. no gym today, hotel gym, travel, injury, re-ordered week). It replaces that day\'s plan in the app immediately and is protected from automatic regeneration. Exercises must be library slugs (see list_exercises; add missing ones with upsert_exercise). Use reps like "8-12", or seconds for timed holds, or minutes for cardio.')]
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
                'reps' => $schema->string()->description('"8-12" or "10"'),
                'seconds' => $schema->integer()->description('Per set, for holds'),
                'minutes' => $schema->string()->description('For cardio, e.g. "20" or "30-40"'),
                'rir' => $schema->string()->description('e.g. "1-2"'),
                'weight' => $schema->number()->description('Target kg (per dumbbell for dumbbell lifts)'),
                'rest_seconds' => $schema->integer(),
                'superset' => $schema->string()->description('Same letter = superset'),
                'technique' => $schema->string()->description('e.g. "Last set to failure", "Myo-reps on the last set"'),
                'notes' => $schema->string(),
            ]))->description('In order')->required(),
            'log_note' => $schema->boolean()->description('Also add a coach note explaining the change (default true)'),
        ];
    }

    protected function run(Request $request): Response
    {
        $request->validate(['title' => 'required|string', 'exercises' => 'required|array|min:1', 'exercises.*.exercise' => 'required']);
        $date = $this->date($request->get('date'));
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

        return $this->json(['saved' => true, 'workout' => Presenter::workout($w)]);
    }
}
