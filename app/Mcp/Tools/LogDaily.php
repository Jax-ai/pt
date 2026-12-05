<?php

namespace App\Mcp\Tools;

use App\Models\DailyLog;
use App\Models\Measurement;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Record daily data the athlete tells you in chat (morning weight, sleep, water, steps, calories, protein, energy 1–5, soreness 1–5, pain 0–10 in the joint(s) of the athlete\'s limitations, period yes/no, notes) and optional tape measurements.')]
class LogDaily extends BaseTool
{
    protected string $name = 'log_daily';

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('Default today'),
            'weight' => $schema->number(), 'sleep_hours' => $schema->number(), 'water_liters' => $schema->number(), 'steps' => $schema->integer(),
            'calories' => $schema->integer(), 'protein_g' => $schema->integer(), 'energy' => $schema->integer(), 'soreness' => $schema->integer(),
            'pain' => $schema->integer()->description('0–10, worst pain today in a limited joint'), 'period' => $schema->boolean(), 'notes' => $schema->string(),
            'waist' => $schema->number(), 'chest' => $schema->number(), 'arm' => $schema->number(), 'thigh' => $schema->number(),
        ];
    }

    protected function run(Request $request): Response
    {
        $date = $this->date($request->get('date'))->toDateString();
        // knee_pain: the name older clients still send.
        $request->merge(['pain' => $request->get('pain') ?? $request->get('knee_pain')]);
        $request->validate(['pain' => 'nullable|integer|between:0,10', 'energy' => 'nullable|integer|between:1,5', 'soreness' => 'nullable|integer|between:1,5', 'period' => 'nullable|boolean']);
        $d = array_filter(collect(['weight', 'sleep_hours', 'water_liters', 'steps', 'calories', 'protein_g', 'energy', 'soreness', 'pain', 'period', 'notes'])->mapWithKeys(fn ($k) => [$k => $request->get($k)])->all(), fn ($v) => $v !== null);
        $m = array_filter(collect(['waist', 'chest', 'arm', 'thigh'])->mapWithKeys(fn ($k) => [$k => $request->get($k)])->all(), fn ($v) => $v !== null);
        if ($d) {
            DailyLog::updateOrCreate(['date' => $date], $d);
        }
        if ($m) {
            Measurement::updateOrCreate(['date' => $date], $m);
        }

        return $this->json(['saved' => true, 'date' => $date, 'daily' => $d, 'measurements' => $m]);
    }
}
