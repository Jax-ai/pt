<?php

namespace App\Mcp\Tools;

use App\Models\Gym;
use App\Models\SessionExercise;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Training locations with their equipment lists (keys from the equipment catalogue), notes, and what was swapped there and why (learned from workouts). Also returns the full equipment catalogue.')]
#[IsReadOnly]
class GetGyms extends BaseTool
{
    protected string $name = 'get_gyms';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request): Response
    {
        return $this->json([
            'equipment_catalogue' => config('pt.equipment'),
            'gyms' => Gym::withCount('sessions')->orderBy('name')->get()->map(fn ($g) => [
                'id' => $g->id, 'name' => $g->name, 'kind' => $g->kind, 'location' => $g->location, 'notes' => $g->notes,
                'equipment' => $g->equipment, 'equipment_notes' => $g->equipment_notes, 'sessions' => $g->sessions_count, 'last_used' => $g->last_used_at?->toDateString(),
                'swaps_here' => SessionExercise::whereNotNull('replaced_exercise_id')->whereHas('session', fn ($q) => $q->where('gym_id', $g->id))->with('exercise', 'replacedExercise')->get()
                    ->map(fn ($se) => ['planned' => $se->replacedExercise?->slug, 'did' => $se->exercise->slug, 'reason' => $se->replacement_reason, 'notes' => $se->replacement_notes]),
            ]),
        ]);
    }
}
