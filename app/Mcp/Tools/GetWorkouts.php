<?php

namespace App\Mcp\Tools;

use App\Models\PlannedWorkout;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Planned workouts (the program as the app will show it) for a date range, with every exercise, prescription, RIR, target weight and planned_exercise_id. Dates accept YYYY-MM-DD, "today", "tomorrow" or "day 42".')]
#[IsReadOnly]
class GetWorkouts extends BaseTool
{
    protected string $name = 'get_workouts';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('Start date (default today)'),
            'to' => $schema->string()->description('End date inclusive (default from + 6 days, max 31 days)'),
        ];
    }

    protected function run(Request $request): Response
    {
        $from = $this->date($request->get('from'));
        $to = $request->get('to') ? $this->date($request->get('to')) : $from->addDays(6);
        $to = $to->gt($from->addDays(31)) ? $from->addDays(31) : $to;
        $list = PlannedWorkout::whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->orderBy('date')->get();

        return $this->json($list->map(fn ($w) => Presenter::workout($w))->values());
    }
}
