<?php

namespace App\Mcp\Tools;

use App\Models\BodyScan;
use App\Models\DailyLog;
use App\Services\ScanAnalyzer;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Create or update a body scan (by scan_id, or by date). Pass any values you read from screenshots, plus your written analysis. Returns the app\'s rule-based analysis.')]
class RecordBodyScan extends BaseTool
{
    protected string $name = 'record_body_scan';

    public function schema(JsonSchema $schema): array
    {
        $fields = ['scan_id' => $schema->integer(), 'date' => $schema->string()->description('YYYY-MM-DD (required for a new scan)'),
            'analysis' => $schema->string()->description('Your interpretation, shown in the app'), 'notes' => $schema->string()];
        foreach (BodyScan::FIELDS as $k => [$label, $unit]) {
            $fields[$k] = $schema->number()->description($label.($unit ? " ($unit)" : ''));
        }

        return $fields;
    }

    protected function run(Request $request): Response
    {
        $scan = $request->get('scan_id') ? BodyScan::findOrFail($request->get('scan_id'))
            : BodyScan::firstOrNew(['date' => $this->date($request->get('date'))->toDateString()], ['source' => 'technogym']);
        foreach (array_keys(BodyScan::FIELDS) as $k) {
            if ($request->get($k) !== null) {
                $scan->{$k} = $request->get($k);
            }
        }
        foreach (['analysis', 'notes'] as $k) {
            if ($request->get($k) !== null) {
                $scan->{$k} = $request->get($k);
            }
        }
        if ($request->get('date')) {
            $scan->date = $this->date($request->get('date'))->toDateString();
        }
        $scan->save();
        if ($scan->weight) {
            DailyLog::updateOrCreate(['date' => $scan->date->toDateString()], ['weight' => $scan->weight]);
        }
        $rule = app(ScanAnalyzer::class)->analyse($scan);
        $scan->update(['analysis_data' => $rule]);

        return $this->json(['saved' => true, 'scan_id' => $scan->id, 'rule_analysis' => $rule]);
    }
}
