<?php

namespace App\Mcp\Tools;

use App\Models\CoachNote;
use App\Services\ProgramService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description(<<<'TXT'
Build (or rebuild) the athlete's whole program in one call: start date and length, phases, the 7-day split and, optionally, a strength-test protocol. The app then plans every day, sets nutrition targets from the phases, and the calendar, dashboard and tracker follow it.
- phases cover days 1..days without overlap. Each: key, name, start_day, end_day, rir ("2" or "1-2"), set_mode (see get_program set_modes; "peak" turns the last 4 days into 2 × pump, rest + walk, scan + pump), optional recovery_cycle_days (split days that become recovery during this phase), deload, focus, notes, and nutrition if you have it (calories together with protein_min/max, carbs and fat_min/max).
- split: up to 7 days (cycle_day 1 = the start date's weekday). type lift / pump / recovery / cardio / rest. Exercises are library slugs (list_exercises; add missing ones with upsert_exercise) with "as listed" sets; phase set modes adjust them. Respect the athlete's limitations (get_overview athlete.limitations): skip their avoid list and joints they can't load.
- strength_test (optional): lifts tested before Day 1 to set starting weights: exercise, reps ("8-10" or "AMRAP"), rest seconds, note. Omit to keep the current protocol; [] removes it.
- Weights are not part of the split: they come from the strength test. Afterwards, set the ones listed under without_weight with set_target_weights. Re-running set_program also drops weights set that way.
Re-running it keeps trained days and days you customised, rebuilds the rest, and removes untrained days outside the new range.
TXT)]
#[IsDestructive]
class SetProgram extends BaseTool
{
    protected string $name = 'set_program';

    public function schema(JsonSchema $schema): array
    {
        $exercise = $schema->object([
            'exercise' => $schema->string()->required()->description('Library slug'),
            'sets' => $schema->integer()->required(),
            'reps' => $schema->string()->description('"8-12" or "10"'),
            'seconds' => $schema->integer()->description('Timed holds'),
            'minutes' => $schema->string()->description('Cardio, e.g. "20-30"'),
            'superset' => $schema->string()->description('Same letter = done back to back'),
            'extra_set_in_intensification' => $schema->boolean(),
            'note' => $schema->string(),
        ]);

        return [
            'start' => $schema->string()->required()->description('Day 1 (YYYY-MM-DD)'),
            'days' => $schema->integer()->required()->description('Program length in days (7–400)'),
            'phases' => $schema->array()->required()->items($schema->object([
                'key' => $schema->string()->required(), 'name' => $schema->string()->required(),
                'start_day' => $schema->integer()->required(), 'end_day' => $schema->integer()->required(),
                'rir' => $schema->string()->required(), 'set_mode' => $schema->string()->enum(array_keys(ProgramService::SET_MODES))->required(),
                'recovery_cycle_days' => $schema->array()->items($schema->integer()),
                'deload' => $schema->boolean(), 'focus' => $schema->string(), 'notes' => $schema->string(),
                'calories' => $schema->integer(), 'protein_min' => $schema->integer(), 'protein_max' => $schema->integer(),
                'carbs' => $schema->integer(), 'fat_min' => $schema->integer(), 'fat_max' => $schema->integer(),
            ])),
            'split' => $schema->array()->required()->items($schema->object([
                'cycle_day' => $schema->integer()->required(), 'name' => $schema->string()->required(),
                'type' => $schema->string()->enum(ProgramService::DAY_TYPES)->required(),
                'focus' => $schema->string(), 'duration' => $schema->string(), 'notes' => $schema->string(),
                'exercises' => $schema->array()->items($exercise),
            ])),
            'strength_test' => $schema->array()->items($schema->object([
                'exercise' => $schema->string()->required(), 'reps' => $schema->string()->required(),
                'rest' => $schema->integer()->description('Rest after the test set, seconds (default 180)'), 'note' => $schema->string(),
            ])),
            'reason' => $schema->string()->description('Explain the program to the athlete – saved as a coach note'),
        ];
    }

    protected function run(Request $request): Response
    {
        $request->validate([
            'start' => 'required|date', 'days' => 'required|integer|between:7,400',
            'phases' => 'required|array|min:1', 'phases.*' => 'array', 'split' => 'required|array|min:1|max:7', 'split.*' => 'array',
            'strength_test' => 'nullable|array', 'strength_test.*' => 'array', 'reason' => 'nullable|string',
        ]);
        $program = $this->program();
        $summary = $program->define($request->all(['start', 'days', 'phases', 'split']) + (
            $request->get('strength_test') !== null ? ['strength_test' => $request->get('strength_test')] : []
        ));
        if ($request->get('reason')) {
            CoachNote::create(['date' => $program->today(), 'type' => 'program_change', 'title' => 'Your program', 'body' => $request->get('reason')]);
        }

        return $this->json(['saved' => true] + $summary + $this->missingWeights());
    }
}
