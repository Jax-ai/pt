<?php

namespace App\Mcp\Tools;

use App\Models\Exercise;
use App\Models\Gym;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Search the exercise library (slugs are what set_workout expects). Filter by text, muscle, equipment key, or a gym (only exercises whose equipment that gym has). Exercises with has_demo=true show a demonstration in the app.')]
#[IsReadOnly]
class ListExercises extends BaseTool
{
    protected string $name = 'list_exercises';

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Text in name/muscles'),
            'muscle' => $schema->string()->description('Primary muscle, e.g. chest, lats, quads, side delts'),
            'equipment' => $schema->string()->description('Equipment key, e.g. dumbbells, cable_station'),
            'gym' => $schema->string()->description('Gym id or name: only exercises doable there'),
            'details' => $schema->boolean()->description('Include instructions/cues (default false)'),
        ];
    }

    protected function run(Request $request): Response
    {
        $gym = null;
        if ($g = $request->get('gym')) {
            $gym = is_numeric($g) ? Gym::find($g) : Gym::where('name', 'like', "%{$g}%")->first();
        }
        $q = mb_strtolower((string) $request->get('search'));
        $list = Exercise::orderBy('name')->get()
            ->filter(fn ($e) => $q === '' || str_contains(mb_strtolower($e->name.' '.$e->slug.' '.implode(' ', $e->primary_muscles ?? [])), $q))
            ->filter(fn ($e) => ! $request->get('muscle') || in_array(mb_strtolower($request->get('muscle')), array_map('mb_strtolower', array_merge($e->primary_muscles ?? [], $e->secondary_muscles ?? [])), true))
            ->filter(fn ($e) => ! $request->get('equipment') || in_array($request->get('equipment'), $e->equipment ?? [], true))
            ->filter(fn ($e) => ! $gym || $gym->supports($e));

        return $this->json([
            'gym' => $gym?->name, 'count' => $list->count(),
            'equipment_keys' => collect(config('pt.equipment'))->collapse()->keys(),
            'exercises' => $list->map(fn ($e) => Presenter::exercise($e, (bool) $request->get('details')))->values(),
        ]);
    }
}
