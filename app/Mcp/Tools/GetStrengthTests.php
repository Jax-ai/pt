<?php

namespace App\Mcp\Tools;

use App\Models\StrengthTest;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Strength-test results: each lift\'s attempts (weight, reps, RIR, knee pain, machine), best e1RM, and notes. These e1RMs set the program\'s target weights.')]
#[IsReadOnly]
class GetStrengthTests extends BaseTool
{
    protected string $name = 'get_strength_tests';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request): Response
    {
        return $this->json(StrengthTest::with('entries.exercise', 'entries.attempts', 'gym')->orderByDesc('date')->get()->map(fn ($t) => [
            'id' => $t->id, 'date' => $t->date->toDateString(), 'status' => $t->status, 'gym' => $t->gym?->name, 'bodyweight' => $t->bodyweight, 'notes' => $t->notes,
            'lifts' => $t->entries->map(fn ($e) => array_filter(['exercise' => $e->exercise->slug, 'target' => $e->target_reps, 'status' => $e->status, 'best_e1rm' => $e->best_e1rm, 'machine' => $e->machine, 'notes' => $e->notes,
                'attempts' => $e->attempts->map(fn ($a) => $a->only(['attempt', 'weight', 'reps', 'rir', 'knee_pain', 'e1rm']))], fn ($v) => $v !== null)),
        ]));
    }
}
