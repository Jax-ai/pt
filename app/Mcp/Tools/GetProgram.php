<?php

namespace App\Mcp\Tools;

use App\Models\Phase;
use App\Models\WorkoutTemplate;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The program\'s structure and rules: phases (days, dates, RIR, set rules, calories/macros), the 7-day split template (Phase-2 working sets), progression and knee rules, and the strength-test protocol.')]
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
        return $this->json([
            'start' => config('pt.program_start'), 'days' => config('pt.program_days'),
            'phases' => Phase::orderBy('start_day')->get()->map(fn ($p) => $p->only(['key', 'name', 'start_day', 'end_day', 'rir', 'set_mode', 'is_deload', 'focus', 'notes', 'calories', 'protein_min', 'protein_max', 'carbs', 'fat_min', 'fat_max']) + ['start_date' => $p->start_date->toDateString(), 'end_date' => $p->end_date->toDateString()]),
            'set_modes' => ['minus_one' => '1 fewer set than listed', 'half' => 'half the sets, weights −10%, RIR 4', 'as_listed' => 'sets as listed; last isolation set to failure',
                'plus_iso' => '+1 set on lateral raises/curls/pushdowns/leg curls; first compound 4–6 reps; drop set or myo-reps on last isolation set', 'peak' => 'days 92–96 half sets same weights RIR 2; 97–98 full-body pump; 99 rest+walk; 100 scan+pump'],
            'split' => WorkoutTemplate::with('exercises.exercise')->orderBy('cycle_day')->get()->map(fn ($t) => [
                'cycle_day' => $t->cycle_day, 'weekday' => $t->weekday, 'name' => $t->name, 'type' => $t->type, 'focus' => $t->focus,
                'exercises' => $t->exercises->map(fn ($e) => array_filter(['exercise' => $e->exercise->slug, 'sets' => $e->sets, 'reps' => $e->rep_min ? $e->rep_min.'-'.$e->rep_max : null,
                    'seconds' => $e->seconds, 'minutes' => $e->minutes_min ? $e->minutes_min.'-'.$e->minutes_max : null, 'superset' => $e->superset, 'extra_set_in_intensification' => $e->extra_set_in_intensification ?: null, 'note' => $e->note])),
            ]),
            'rules' => [
                'progression' => 'Double progression: top of the rep range on every set at the target RIR → +2.5 kg upper / +5 kg lower (machines: one pin). Within range → same weight, beat one set by a rep. Below the range → −5%. Failing early 2 sessions running across several lifts → check sleep/food, consider an early deload.',
                'e1rm' => 'e1RM = weight × (1 + (reps + RIR)/30). Working weight = e1RM ÷ (1 + (target reps + target RIR)/30), rounded down to 2.5 kg.',
                'knee' => 'Pain ≤3/10 OK if gone next morning; more → swap that week. Swaps: hack squat → shorter-ROM leg press or box squat; reverse lunge → cable pull-through; leg extension → drop or top half only. No heavy free-bar back squat. 3-s lowering on squats/presses.',
                'calories' => 'Every Monday compare weekly average weight: <+0.2 kg two weeks running → +150 kcal (35 g carbs); +0.2–0.4 → no change; >+0.5 → −150 kcal.',
                'warning_signs' => 'Waist +2 cm over 4 weeks → −150 kcal. Strength flat/dropping 2 weeks → more sleep, +150 kcal carbs, check deloads. Sleep <6 h several nights → drop 1 set per exercise.',
                'cardio' => 'Two easy 30–40 min bike sessions/week (days 3 and 7) + 7–9k steps/day.',
                'peak_week' => 'Do not cut water or sodium.',
            ],
            'strength_test' => config('pt.strength_test'),
            'meal_plan' => '5 meals ≈ 3,020 kcal, 190 g protein, 395 g carbs, 70 g fat. Boosters of 150 kcal when calories rise.',
        ]);
    }
}
