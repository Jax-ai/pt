<?php

namespace App\Mcp\Tools;

use App\Models\DailyLog;
use App\Models\Measurement;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Record daily data the athlete tells you in chat (morning weight, sleep, water, steps, calories, protein, energy 1–5, soreness 1–5, knee pain 0–10, notes) and optional tape measurements.')]
class LogDaily extends BaseTool
{
    protected string $name = 'log_daily';

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('Default today'),
            'weight' => $schema->number(), 'sleep_hours' => $schema->number(), 'water_liters' => $schema->number(), 'steps' => $schema->integer(),
            'calories' => $schema->integer(), 'protein_g' => $schema->integer(), 'energy' => $schema->integer(), 'soreness' => $schema->integer(),
            'knee_pain' => $schema->integer(), 'notes' => $schema->string(),
            'waist' => $schema->number(), 'chest' => $schema->number(), 'arm' => $schema->number(), 'thigh' => $schema->number(),
        ];
    }

    protected function run(Request $request): Response
    {
        $date = $this->date($request->get('date'))->toDateString();
        $d = array_filter(collect(['weight', 'sleep_hours', 'water_liters', 'steps', 'calories', 'protein_g', 'energy', 'soreness', 'knee_pain', 'notes'])->mapWithKeys(fn ($k) => [$k => $request->get($k)])->all(), fn ($v) => $v !== null);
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
