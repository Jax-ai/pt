<?php

namespace App\Mcp\Tools;

use App\Models\WorkoutSession;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Logged workout sessions with every set (kg, reps, RIR, failure, joint pain, e1RM), swaps with reasons, skips, per-exercise notes, and session difficulty/energy/notes. Use it to apply the progression rules and review training.')]
#[IsReadOnly]
class GetSessions extends BaseTool
{
    protected string $name = 'get_sessions';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('Start date (default 14 days ago)'),
            'to' => $schema->string()->description('End date (default today)'),
            'include_sets' => $schema->boolean()->description('Include individual sets (default true)'),
            'include_active' => $schema->boolean()->description('Include an in-progress session (default true)'),
        ];
    }

    protected function run(Request $request): Response
    {
        $from = $this->date($request->get('from'), $this->program()->today()->subDays(14));
        $to = $this->date($request->get('to'));
        $statuses = $request->get('include_active', true) ? ['completed', 'active'] : ['completed'];
        $list = WorkoutSession::whereIn('status', $statuses)->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())->orderBy('date')->get();

        return $this->json($list->map(fn ($s) => Presenter::session($s, (bool) $request->get('include_sets', true)))->values());
    }
}
