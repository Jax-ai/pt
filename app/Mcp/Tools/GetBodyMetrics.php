<?php

namespace App\Mcp\Tools;

use App\Models\DailyLog;
use App\Models\Measurement;
use App\Models\NutritionTarget;
use App\Services\StatsService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Daily logs (morning weight, sleep, water, steps, calories, protein, energy, soreness, joint pain for the athlete\'s limitations, period days), weekly average weights (program weeks start on the program\'s start weekday), the weekly calorie rule result for the athlete\'s goal, tape measurements, and the nutrition-target history.')]
#[IsReadOnly]
class GetBodyMetrics extends BaseTool
{
    protected string $name = 'get_body_metrics';

    public function schema(JsonSchema $schema): array
    {
        return ['days' => $schema->integer()->description('Daily logs look-back (default 28)')];
    }

    protected function run(Request $request): Response
    {
        $stats = app(StatsService::class);
        $since = $this->program()->today()->subDays((int) ($request->get('days') ?? 28))->toDateString();

        return $this->json([
            'daily' => DailyLog::whereDate('date', '>=', $since)->orderBy('date')->get()->map(fn ($d) => array_filter(['date' => $d->date->toDateString()] + $d->only(['weight', 'sleep_hours', 'water_liters', 'steps', 'calories', 'protein_g', 'energy', 'soreness', 'pain', 'period', 'creatine', 'notes']), fn ($v) => $v !== null)),
            'weekly_averages' => $stats->weeklyWeights(),
            'calorie_rule' => $stats->calorieAdvice(),
            'target_weight_today' => $stats->targetWeightOn($this->program()->today()),
            'measurements_cm' => Measurement::orderBy('date')->get()->map(fn ($m) => array_filter(['date' => $m->date->toDateString()] + $m->only(['waist', 'chest', 'arm', 'thigh', 'hips', 'notes']), fn ($v) => $v !== null)),
            'nutrition_targets' => NutritionTarget::orderBy('effective_from')->get()->map(fn ($n) => ['from' => $n->effective_from->toDateString()] + $n->only(['calories', 'protein_min', 'protein_max', 'carbs', 'fat_min', 'fat_max', 'reason', 'source'])),
            'warnings' => $stats->warnings(),
        ]);
    }
}
