<?php

namespace App\Mcp\Tools;

use App\Models\PhotoAnalysis;
use App\Services\PhysiqueService;
use App\Support\Physique;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Update the 3D muscle map from photos (progress photos, gym photos shared in chat, or the athlete\'s description). Rate each VISIBLE muscle on the 1–10 scale for the athlete\'s sex (get_muscle_map scale). Men: 1 untrained, 3 recreational, 5 athletic (years of training), 7 Men\'s Physique competitor, 8 Classic Physique / near natural limit, 10 open bodybuilder. Women: 1 untrained, 3 some tone, 5 athletic, 7 bikini / fitness competitor, 8 wellness / figure, 10 women\'s bodybuilding. Muscles you leave out keep their previous level. Each save is a new snapshot (history in get_muscle_map). Optionally set the target tier. Returns the updated gaps.')]
class SaveMuscleMap extends BaseTool
{
    protected string $name = 'save_muscle_map';

    public function schema(JsonSchema $schema): array
    {
        return [
            'muscles' => $schema->array()->items($schema->object([
                'muscle' => $schema->string()->enum(array_keys(Physique::MUSCLES))->required(),
                'level' => $schema->number()->description('1–10, decimals allowed')->required(),
                'notes' => $schema->string()->description('What you see: shape, fullness, separation, what is lagging'),
                'confidence' => $schema->string()->enum(['high', 'medium', 'low']),
            ]))->description('Only muscles you can actually judge')->required(),
            'date' => $schema->string()->description('Date of the photos (default today)'),
            'summary' => $schema->string()->description('2–3 sentences: overall development, proportions, priorities'),
            'photo_ids' => $schema->array()->items($schema->integer()),
            'photo_analysis_id' => $schema->integer()->description('Link to a save_photo_analysis result'),
            'target' => $schema->string()->enum(Physique::allTierKeys())->description('Change the athlete\'s target physique tier'),
        ];
    }

    protected function run(Request $request): Response
    {
        $physique = app(PhysiqueService::class);
        $analysisId = $request->get('photo_analysis_id');
        $map = $physique->save($request->get('muscles') ?? [], [
            'date' => $this->date($request->get('date')), 'source' => 'claude', 'model' => 'claude (mcp)',
            'summary' => $request->get('summary'), 'photo_ids' => $request->get('photo_ids'),
            'photo_analysis_id' => $analysisId && PhotoAnalysis::whereKey($analysisId)->exists() ? $analysisId : null,
        ]);
        if ($request->get('target')) {
            $physique->setTarget($request->get('target'));
        }

        return $this->json(['saved' => true, 'id' => $map->id, 'rated' => $map->rated] + $physique->report());
    }
}
