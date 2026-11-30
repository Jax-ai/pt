<?php

namespace App\Mcp\Tools;

use App\Models\Gym;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Create or update a training location and its equipment (use catalogue keys from get_gyms; free-text items are kept too). Use it to save the results of the gym equipment questionnaire. equipment replaces the list unless mode=add/remove.')]
class UpsertGym extends BaseTool
{
    protected string $name = 'upsert_gym';

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->integer()->description('Existing gym id (or match by name)'),
            'name' => $schema->string()->required(),
            'kind' => $schema->string()->enum(['gym', 'home', 'hotel', 'outdoor']),
            'location' => $schema->string(),
            'notes' => $schema->string()->description('Busy times, quirks, weight ranges'),
            'equipment' => $schema->array()->items($schema->string()),
            'equipment_notes' => $schema->object()->description('Map of equipment key → note, e.g. {"dumbbells": "2.5–40 kg"}'),
            'mode' => $schema->string()->enum(['replace', 'add', 'remove'])->description('Default replace'),
        ];
    }

    protected function run(Request $request): Response
    {
        $gym = $request->get('id') ? Gym::findOrFail($request->get('id')) : (Gym::where('name', $request->get('name'))->first() ?? new Gym(['kind' => 'gym']));
        $gym->fill(array_filter(['name' => $request->get('name'), 'kind' => $request->get('kind'), 'location' => $request->get('location'), 'notes' => $request->get('notes')], fn ($v) => $v !== null));
        if (($eq = $request->get('equipment')) !== null) {
            $cur = $gym->equipment ?? [];
            $gym->equipment = array_values(array_unique(match ($request->get('mode') ?? 'replace') {
                'add' => array_merge($cur, $eq), 'remove' => array_diff($cur, $eq), default => $eq,
            }));
        }
        if ($n = $request->get('equipment_notes')) {
            $gym->equipment_notes = array_merge($gym->equipment_notes ?? [], $n);
        }
        $gym->save();
        $known = collect(config('pt.equipment'))->collapse()->keys();

        return $this->json(['saved' => true, 'gym' => $gym->only(['id', 'name', 'kind', 'location', 'notes', 'equipment', 'equipment_notes']),
            'unrecognised_equipment' => array_values(array_diff($gym->equipment ?? [], $known->all()))]);
    }
}
