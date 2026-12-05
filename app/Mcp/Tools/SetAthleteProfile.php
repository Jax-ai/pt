<?php

namespace App\Mcp\Tools;

use App\Models\BodyScan;
use App\Support\AthleteProfile;
use App\Support\Goal;
use App\Support\Sex;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Validation\Rule;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description(<<<'TXT'
Update the athlete's profile: name, sex, birth date, height, goal (lean_bulk, recomposition, fat_loss, weight_loss, maintenance), planned weekly weight change (kg/week, negative to lose), start weight, target weight range, a coach brief (free text you keep about this athlete: plan summary, cardio, meal plan, preferences – shown back to you in get_overview), and the body-composition targets for the end of the program. Send only what changes. body_targets replaces all targets when given.
The goal and weekly rate drive the dashboard's weight trajectory, the weekly calorie rule and how scans are read; sex sets body-composition norms and the muscle map's physique tiers.
TXT)]
class SetAthleteProfile extends BaseTool
{
    protected string $name = 'set_athlete_profile';

    /** Body-composition metrics a target can be set for. */
    private function metrics(): array
    {
        return [...array_keys(BodyScan::FIELDS), 'ecw_tbw'];
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'name' => $schema->string(),
            'sex' => $schema->string()->enum(array_keys(Sex::options())),
            'birth_date' => $schema->string()->description('YYYY-MM-DD'),
            'height_cm' => $schema->number(),
            'goal' => $schema->string()->enum(array_keys(Goal::options())),
            'weekly_rate' => $schema->number()->description('kg/week: e.g. 0.3 lean bulk, -0.4 fat loss, 0 recomposition'),
            'start_weight' => $schema->number()->description('Weight at the start of the program (kg)'),
            'target_weight_min' => $schema->number(), 'target_weight_max' => $schema->number(),
            'coach_brief' => $schema->string()->description('Replaces the whole brief'),
            'body_targets' => $schema->array()->items($schema->object([
                'metric' => $schema->string()->enum($this->metrics())->required(),
                'min' => $schema->number(), 'max' => $schema->number(),
                'now' => $schema->number()->description('Value at the start (defaults to the first scan)'),
            ]))->description('End-of-program targets, e.g. body_fat_pct 22–24, smm ≥ 26'),
        ];
    }

    protected function run(Request $request): Response
    {
        $request->validate(AthleteProfile::rules() + [
            'body_targets' => ['nullable', 'array', 'max:20'],
            'body_targets.*.metric' => ['required', Rule::in($this->metrics())],
            'body_targets.*.min' => ['nullable', 'numeric'], 'body_targets.*.max' => ['nullable', 'numeric'], 'body_targets.*.now' => ['nullable', 'numeric'],
        ]);
        $athlete = $this->program()->athlete();
        $attributes = AthleteProfile::clean(collect($request->all())->only(AthleteProfile::FIELDS)->all());
        if ($request->get('body_targets') !== null) {
            $attributes['body_targets'] = collect($request->get('body_targets'))->filter(fn ($t) => isset($t['min']) || isset($t['max']))
                ->mapWithKeys(fn (array $t) => [$t['metric'] => [
                    'now' => $t['now'] ?? null, 'min' => $t['min'] ?? null, 'max' => $t['max'] ?? null,
                    'unit' => $t['metric'] === 'ecw_tbw' ? '' : BodyScan::FIELDS[$t['metric']][1],
                    'label' => $t['metric'] === 'ecw_tbw' ? 'ECW / TBW' : BodyScan::FIELDS[$t['metric']][0],
                ]])->all() ?: null;
        }
        $athlete->update($attributes);

        return $this->json(['saved' => array_keys($attributes), 'athlete' => $athlete->fresh()->profileForCoach()]);
    }
}
