<?php

namespace App\Mcp\Tools;

use App\Models\PhotoAnalysis;
use App\Services\PhysiqueService;
use App\Support\Physique;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Save your analysis of progress photos so it appears under that check-in in the app. Score each visible region 1–10 with change vs baseline. Also pass `muscles` (1–10 per visible muscle group, see get_muscle_map for the scale) to update the 3D muscle map. Use after get_progress_photos.')]
class SavePhotoAnalysis extends BaseTool
{
    protected string $name = 'save_photo_analysis';

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('Date of the photos analysed')->required(),
            'photo_ids' => $schema->array()->items($schema->integer()),
            'compared_to' => $schema->string()->description('Baseline date compared against'),
            'summary' => $schema->string()->required(),
            'overall_score' => $schema->integer()->description('1–100'),
            'body_fat_low' => $schema->number(), 'body_fat_high' => $schema->number(),
            'regions' => $schema->array()->items($schema->object([
                'region' => $schema->string()->required(), 'score' => $schema->integer()->required(),
                'change' => $schema->string()->enum(['improved', 'same', 'regressed', 'no baseline', 'not visible']), 'notes' => $schema->string(),
            ])),
            'symmetry' => $schema->string(), 'posture' => $schema->string(), 'conditions' => $schema->string(), 'comparison' => $schema->string(),
            'strengths' => $schema->array()->items($schema->string()), 'focus_areas' => $schema->array()->items($schema->string()),
            'actions' => $schema->array()->items($schema->string())->description('Concrete training/nutrition changes'),
            'muscles' => $schema->array()->items($schema->object([
                'muscle' => $schema->string()->enum(array_keys(Physique::MUSCLES))->required(),
                'level' => $schema->number()->description('1–10 development scale')->required(),
                'notes' => $schema->string(),
            ]))->description('Per-muscle ratings for the 3D muscle map – visible muscles only'),
        ];
    }

    protected function run(Request $request): Response
    {
        $physique = app(PhysiqueService::class);
        // Validate muscle ratings first, and save analysis + muscle map together, so a bad rating never leaves half a save.
        $muscles = $request->get('muscles') ? $physique->normalise($request->get('muscles')) : [];

        return DB::transaction(fn () => $this->store($request, $physique, $muscles));
    }

    private function store(Request $request, PhysiqueService $physique, array $muscles): Response
    {
        $a = PhotoAnalysis::create([
            'date' => $this->date($request->get('date'))->toDateString(), 'photo_ids' => $request->get('photo_ids'),
            'compared_to' => $request->get('compared_to') ? $this->date($request->get('compared_to'))->toDateString() : null,
            'source' => 'claude', 'model' => 'claude (mcp)', 'summary' => $request->get('summary'),
            'scores' => ['overall' => $request->get('overall_score')], 'regions' => $request->get('regions'),
            'body_fat_low' => $request->get('body_fat_low'), 'body_fat_high' => $request->get('body_fat_high'),
            'recommendations' => ['strengths' => $request->get('strengths') ?? [], 'focus_areas' => $request->get('focus_areas') ?? [], 'actions' => $request->get('actions') ?? []],
            'raw' => array_filter(['symmetry' => $request->get('symmetry'), 'posture' => $request->get('posture'), 'conditions' => $request->get('conditions'), 'comparison' => $request->get('comparison')]),
        ]);

        $map = $muscles ? $physique->save($muscles, [
            'date' => $a->date, 'source' => 'claude', 'model' => 'claude (mcp)', 'photo_analysis_id' => $a->id,
            'photo_ids' => $a->photo_ids, 'summary' => $a->summary,
        ]) : null;

        return $this->json(['saved' => true, 'id' => $a->id, 'muscle_map' => $map ? ['id' => $map->id, 'rated' => $map->rated] : 'not updated – pass muscles to update the 3D muscle map']);
    }
}
