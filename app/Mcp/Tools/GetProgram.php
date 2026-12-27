<?php

namespace App\Mcp\Tools;

use App\Models\Phase;
use App\Models\WorkoutTemplate;
use App\Services\ProgramService;
use App\Services\StatsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The athlete\'s program structure and rules: start date and length, phases (days, dates, RIR, set mode, recovery days, calories/macros), the 7-day split template, progression, limitation and calorie rules, and the strength-test protocol. Empty until set_program has run.')]
#[IsReadOnly]
class GetProgram extends BaseTool
{
    protected string $name = 'get_program';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request): Response
    {
        $athlete = $this->program()->athlete();

        return $this->json([
            'has_program' => $athlete->hasProgram(),
            'start' => $athlete->program_start?->toDateString(), 'days' => $athlete->program_days,
            'goal' => $athlete->goalEnum()->value,
            'phases' => Phase::orderBy('start_day')->get()->map(fn ($p) => array_filter($p->only(['key', 'name', 'start_day', 'end_day', 'rir', 'set_mode', 'recovery_cycle_days', 'is_deload', 'focus', 'notes', 'calories', 'protein_min', 'protein_max', 'carbs', 'fat_min', 'fat_max']), fn ($v) => $v !== null) + ['start_date' => $p->start_date->toDateString(), 'end_date' => $p->end_date->toDateString()]),
            'set_modes' => ProgramService::SET_MODES,
            'split' => WorkoutTemplate::with('exercises.exercise')->orderBy('cycle_day')->get()->map(fn ($t) => [
                'cycle_day' => $t->cycle_day, 'weekday' => $t->weekday, 'name' => $t->name, 'type' => $t->type, 'focus' => $t->focus,
                'exercises' => $t->exercises->map(fn ($e) => array_filter(['exercise' => $e->exercise->slug, 'sets' => $e->sets, 'reps' => $e->rep_min ? $e->rep_min.'-'.$e->rep_max : null,
                    'seconds' => $e->seconds, 'minutes' => $e->minutes_min ? $e->minutes_min.'-'.$e->minutes_max : null, 'superset' => $e->superset, 'extra_set_in_intensification' => $e->extra_set_in_intensification ?: null, 'note' => $e->note])),
            ]),
            'rules' => [
                'progression' => 'Double progression: top of the rep range on every set at the target RIR → one step up (barbell +5 kg; dumbbell +2 kg per hand, +4 kg for legs; cable/machine +2.5 kg, +5 kg for legs, or one pin). Within range → same weight, beat one set by a rep. Below the range → about −5%, at least one step. A planned target weight always wins over this rule in the tracker, so move planned weights up yourself (set_target_weights). Failing early 2 sessions running across several lifts → check sleep/food, consider an early deload.',
                'e1rm' => 'e1RM = weight × (1 + (reps + RIR)/30). Working weight = e1RM ÷ (1 + (target reps + target RIR)/30), rounded down to a multiple of 5 kg (barbell), 2 kg (dumbbell) or 2.5 kg (cable/machine).',
                'limitations' => $athlete->limitationList()
                    ? 'For each limitation: pain above its pain_limit (0–10) during an exercise that loads the joint, or still there next morning → swap that exercise for the week. Exercises list the joints they load (list_exercises → joints). "avoid" slugs are never programmed; "caps" are max kg per exercise slug and the app never suggests more. Change them with set_limitations.'
                    : 'No limitations recorded. If the athlete mentions an injury, record it with set_limitations.',
                'athlete_limitations' => $athlete->limitationList(),
                'calories' => app(StatsService::class)->calorieRule(),
                'warning_signs' => 'Waist moving the wrong way for the goal over 4 weeks → adjust 150 kcal. Strength flat/dropping 2 weeks → more sleep, more carbs around training, check deloads. Sleep <6 h several nights → drop 1 set per exercise. Pain above the limit → swap the lift.',
                'recovery_days' => 'A phase\'s recovery_cycle_days turn those split days into recovery days (easy cardio + mobility) during that phase.',
            ],
            'strength_test' => $athlete->strengthTestProtocol() ?: null,
            'coach_brief' => $athlete->coach_brief,
        ]);
    }
}
