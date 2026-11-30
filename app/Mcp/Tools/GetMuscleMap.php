<?php

namespace App\Mcp\Tools;

use App\Services\PhysiqueService;
use App\Support\Physique;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('The 3D muscle map: each muscle group\'s development level (1–10 scale), the target physique tier (lean → open bodybuilding) and the gaps: % of target size and proportion vs the target. Read before rating muscles from photos (save_muscle_map) or planning extra volume for lagging parts.')]
class GetMuscleMap extends BaseTool
{
    protected string $name = 'get_muscle_map';

    public function schema(JsonSchema $schema): array
    {
        return [
            'tier' => $schema->string()->enum(array_keys(Physique::TIERS))->description('Compare with this tier instead of the athlete\'s chosen target'),
        ];
    }

    protected function run(Request $request): Response
    {
        return $this->json(app(PhysiqueService::class)->report($request->get('tier')));
    }
}
