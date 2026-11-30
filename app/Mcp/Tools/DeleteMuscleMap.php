<?php

namespace App\Mcp\Tools;

use App\Services\PhysiqueService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Delete one muscle map snapshot (e.g. rated from bad photos or by mistake). The 3D body falls back to the previous snapshot. Ids are in get_muscle_map history.snapshots. Confirm with the athlete first.')]
#[IsDestructive]
class DeleteMuscleMap extends BaseTool
{
    protected string $name = 'delete_muscle_map';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->required(),
        ];
    }

    protected function run(Request $request): Response
    {
        $physique = app(PhysiqueService::class);
        $physique->delete((int) $request->get('id'));
        $now = $physique->current();

        return $this->json(['deleted' => (int) $request->get('id'), 'now_showing' => collect($now)->only(['id', 'date', 'source_label', 'estimated'])->all()]);
    }
}
