<?php

namespace App\Mcp\Tools;

use App\Services\PhysiqueService;
use App\Support\Physique;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Description('Set the athlete\'s target physique tier on the 3D muscle map. Men: lean, fit, athletic, mens_physique, classic, open (classic and open are beyond most natural lifters). Women: lean, fit (toned), athletic, bikini, wellness, figure, womens_physique (figure and womens_physique are beyond most natural lifters). Use the tiers for the athlete\'s sex (get_overview athlete.sex). The muscle map compares every muscle with this tier. Agree it with the athlete first. Returns the gaps against the new target.')]
#[IsIdempotent]
class SetPhysiqueTarget extends BaseTool
{
    protected string $name = 'set_physique_target';

    public function schema(JsonSchema $schema): array
    {
        return [
            'tier' => $schema->string()->enum(Physique::allTierKeys())->required(),
        ];
    }

    protected function run(Request $request): Response
    {
        $physique = app(PhysiqueService::class);
        $physique->setTarget((string) $request->get('tier'));
        $report = $physique->report();

        return $this->json([
            'target_tier' => $report['target_tier'],
            'description' => Physique::tier($report['target_tier'], $report['sex'])['description'],
            'overall_pct_of_target' => $report['overall_pct_of_target'],
            'biggest_gaps' => $report['biggest_gaps'],
            'lagging_proportions' => $report['lagging_proportions'],
        ]);
    }
}
