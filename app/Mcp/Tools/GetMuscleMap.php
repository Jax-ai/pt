<?php

namespace App\Mcp\Tools;

use App\Models\MuscleMap;
use App\Services\PhysiqueService;
use App\Support\Physique;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('The 3D muscle map (app page /physique). Returns: the 1–10 scale, every muscle group\'s level and Claude\'s notes, the physique tiers for the athlete\'s sex (men: lean → open bodybuilding; women: lean → women\'s physique), the saved target tier, size % and proportion % vs the target, overall % of target, biggest gaps, exercises per muscle, and history (snapshots plus level change per muscle since the first and the previous snapshot). Read this before save_muscle_map, set_physique_target or planning extra volume for lagging muscles.')]
#[IsReadOnly]
class GetMuscleMap extends BaseTool
{
    protected string $name = 'get_muscle_map';

    public function schema(JsonSchema $schema): array
    {
        return [
            'tier' => $schema->string()->enum(Physique::allTierKeys())->description('Compare with this tier instead of the saved target (does not change it)'),
            'snapshot_id' => $schema->integer()->description('Show a past snapshot (ids are in history.snapshots) instead of the latest'),
        ];
    }

    protected function run(Request $request): Response
    {
        $snapshot = $request->get('snapshot_id') ? MuscleMap::find($request->get('snapshot_id')) : null;
        if ($request->get('snapshot_id') && ! $snapshot) {
            return Response::error('No muscle map snapshot with id '.$request->get('snapshot_id').'. See history.snapshots in get_muscle_map.');
        }

        return $this->json(app(PhysiqueService::class)->report($request->get('tier'), $snapshot));
    }
}
