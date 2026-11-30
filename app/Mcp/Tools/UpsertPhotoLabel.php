<?php

namespace App\Mcp\Tools;

use App\Models\PhotoLabel;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Create or update a pose, scene or lighting condition that progress photos can be sorted into (e.g. a new pose "lat_spread", a scene "bathroom_mirror", a lighting "evening_downlight"). Write a description of what identifies it visually so future photos are tagged consistently. Check list_progress_photos first and reuse existing labels where they fit.')]
class UpsertPhotoLabel extends BaseTool
{
    protected string $name = 'upsert_photo_label';

    public function schema(JsonSchema $schema): array
    {
        return [
            'kind' => $schema->string()->enum(PhotoLabel::KINDS)->required(),
            'key' => $schema->string()->description('snake_case key; made from the name if omitted. An existing key updates that label.'),
            'name' => $schema->string()->description('Short display name, e.g. "Bathroom mirror"')->required(),
            'description' => $schema->string()->description('What identifies it in a photo: location, background, light direction/colour, time of day, camera distance'),
            'sort' => $schema->integer()->description('Display order (standard poses use 10–70)'),
        ];
    }

    protected function run(Request $request): Response
    {
        $request->validate([
            'kind' => 'required|in:'.implode(',', PhotoLabel::KINDS),
            'name' => 'required|string|max:60',
            'key' => 'nullable|string|max:40',
            'description' => 'nullable|string|max:1000',
            'sort' => 'nullable|integer|min:0|max:1000',
        ]);
        $key = Str::snake(Str::ascii($request->get('key') ?: $request->get('name')));
        $key = trim(preg_replace('/[^a-z0-9_]+/', '_', strtolower($key)), '_');

        $label = PhotoLabel::firstOrNew(['kind' => $request->get('kind'), 'key' => $key]);
        $label->fill(array_filter(['name' => $request->get('name'), 'description' => $request->get('description'), 'sort' => $request->get('sort')], fn ($v) => $v !== null));
        $label->save();

        return $this->json([
            'saved' => true,
            'label' => $label->only(['kind', 'key', 'name', 'description', 'sort']),
            'all_'.$label->kind.'s' => PhotoLabel::names($label->kind),
        ]);
    }
}
