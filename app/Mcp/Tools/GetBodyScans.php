<?php

namespace App\Mcp\Tools;

use App\Models\BodyScan;
use App\Services\ScanAnalyzer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('All Technogym body scans (weight, fat %, fat mass, skeletal muscle, fat-free mass, soft lean mass, water ECW/ICW/TBW, phase angle, bone mineral, BMR, score) plus the app\'s rule-based analysis of the latest scan (lean share of gain, hydration, FFMI, targets). Use get_scan_screenshots to see uploaded screenshots.')]
#[IsReadOnly]
class GetBodyScans extends BaseTool
{
    protected string $name = 'get_body_scans';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request): Response
    {
        $scans = BodyScan::orderBy('date')->get();
        $latest = $scans->last();

        return $this->json([
            'height_cm' => $this->program()->athlete()->height_cm,
            'sex' => $this->program()->athlete()->sex,
            'targets_end_of_program' => $this->program()->athlete()->bodyTargets() ?: null,
            'scans' => $scans->map(fn ($s) => array_filter(['id' => $s->id, 'date' => $s->date->toDateString(), 'ecw_tbw' => $s->ecwTbw(), 'ffmi' => $s->ffmi(),
                'screenshots' => count($s->screenshots ?? []), 'analysis' => $s->analysis, 'notes' => $s->notes] + $s->only(array_keys(BodyScan::FIELDS)), fn ($v) => $v !== null)),
            'latest_analysis' => $latest ? app(ScanAnalyzer::class)->analyse($latest) : null,
        ]);
    }
}
