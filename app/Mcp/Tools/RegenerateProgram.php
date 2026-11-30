<?php

namespace App\Mcp\Tools;

use App\Models\PlannedWorkout;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Description('Rebuild planned days from the split template + phase rules + latest strength-test weights. By default custom days (set by you or the athlete) and already-trained days are kept; reset_custom=true reverts custom days in range back to the program.')]
#[IsDestructive]
class RegenerateProgram extends BaseTool
{
    protected string $name = 'regenerate_program';

    public function schema(JsonSchema $schema): array
    {
        return [
            'from' => $schema->string()->description('Default today'),
            'to' => $schema->string()->description('Default Day 100'),
            'reset_custom' => $schema->boolean()->description('Also overwrite custom days in the range (default false)'),
        ];
    }

    protected function run(Request $request): Response
    {
        $p = $this->program();
        $from = max(1, $p->dayNumber($this->date($request->get('from'))));
        $to = $request->get('to') ? min(100, $p->dayNumber($this->date($request->get('to')))) : 100;
        if ($request->get('reset_custom')) {
            PlannedWorkout::where('is_custom', true)->whereBetween('day_number', [$from, $to])->whereDoesntHave('sessions', fn ($q) => $q->where('status', '!=', 'abandoned'))->update(['is_custom' => false]);
        }

        return $this->json(['regenerated_days' => $p->generate($from, $to)]);
    }
}
