<?php

namespace App\Mcp\Tools;

use App\Models\CoachNote;
use App\Models\NutritionTarget;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Set new daily calorie and macro targets from a date (e.g. the Monday +/−150 kcal adjustment). Shown on the dashboard from that date on.')]
class SetNutritionTarget extends BaseTool
{
    protected string $name = 'set_nutrition_target';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('Effective date (default today)'),
            'calories' => $schema->integer()->required(),
            'protein_min' => $schema->integer(), 'protein_max' => $schema->integer(), 'carbs' => $schema->integer()->required(),
            'fat_min' => $schema->integer(), 'fat_max' => $schema->integer(),
            'reason' => $schema->string()->required(),
        ];
    }

    protected function run(Request $request): Response
    {
        $prev = NutritionTarget::forDate($this->date($request->get('from'))->toDateString());
        $n = NutritionTarget::create([
            'effective_from' => $this->date($request->get('from'))->toDateString(), 'calories' => $request->get('calories'), 'carbs' => $request->get('carbs'),
            'protein_min' => $request->get('protein_min') ?? $prev?->protein_min ?? 170, 'protein_max' => $request->get('protein_max') ?? $prev?->protein_max ?? 190,
            'fat_min' => $request->get('fat_min') ?? $prev?->fat_min ?? 65, 'fat_max' => $request->get('fat_max') ?? $prev?->fat_max ?? 80,
            'reason' => $request->get('reason'), 'source' => 'claude',
        ]);
        CoachNote::create(['date' => $this->program()->today(), 'type' => 'program_change', 'title' => 'Calories → '.number_format($n->calories).' kcal', 'body' => $request->get('reason')]);

        return $this->json(['saved' => true, 'target' => $n]);
    }
}
