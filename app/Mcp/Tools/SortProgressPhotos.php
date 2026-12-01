<?php

namespace App\Mcp\Tools;

use App\Models\PhotoLabel;
use App\Models\ProgressPhoto;
use App\Support\PhotoAlignment;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Sort progress photos: set the pose, scene and lighting of each photo after looking at it with get_progress_photos (use unsorted=true for photos that still need sorting). Values are label keys from list_progress_photos; add a missing pose, scene or lighting with upsert_photo_label first. Also mark body landmarks (pixel coordinates in the image exactly as get_progress_photos showed it, with that image size) so the app can line photos up in its before/after slider. Fields you leave out are unchanged.')]
class SortProgressPhotos extends BaseTool
{
    protected string $name = 'sort_progress_photos';

    public function schema(JsonSchema $schema): array
    {
        return [
            'photos' => $schema->array()->items($schema->object([
                'id' => $schema->integer()->required(),
                'pose' => $schema->string()->description('Pose key, e.g. front, side_flexed'),
                'scene' => $schema->string()->description('Scene key'),
                'lighting' => $schema->string()->description('Lighting key'),
                'notes' => $schema->string()->description('Anything worth knowing when comparing, e.g. "pumped after training", "further from camera"'),
                'landmarks' => $schema->object(array_merge([
                    'image_width' => $schema->integer()->description('Width in pixels of the image you marked (as get_progress_photos reported it)')->required(),
                    'image_height' => $schema->integer()->description('Height in pixels of the image you marked')->required(),
                ], collect(PhotoAlignment::LANDMARKS)->map(fn ($meta) => $schema->array()->items($schema->number())->description('[x, y] pixels: '.$meta['label'].'. Leave out if not visible.'))->all()))
                    ->description('Skeletal landmarks for lining photos up. Place each point on the exact anatomical spot, not on clothing or a muscle outline. left/right mean the side of the IMAGE, not the person. Only include points you can see.'),
            ]))->required(),
        ];
    }

    protected function run(Request $request): Response
    {
        $request->validate([
            'photos' => 'required|array|min:1|max:50', 'photos.*.id' => 'required|integer',
            'photos.*.landmarks' => 'nullable|array', 'photos.*.landmarks.image_width' => 'required_with:photos.*.landmarks|integer|min:1',
            'photos.*.landmarks.image_height' => 'required_with:photos.*.landmarks|integer|min:1',
        ]);
        $items = collect($request->get('photos'));

        // Check everything first so a bad key doesn't leave half the batch sorted.
        $problems = [];
        $photos = ProgressPhoto::whereIn('id', $items->pluck('id'))->get()->keyBy('id');
        foreach ($items as $item) {
            if (! $photos->has($item['id'])) {
                $problems[] = "No photo with id {$item['id']}.";
            }
            foreach (PhotoLabel::KINDS as $kind) {
                if (isset($item[$kind]) && ! array_key_exists($item[$kind], PhotoLabel::names($kind))) {
                    $problems[] = "Unknown {$kind} '{$item[$kind]}' (photo {$item['id']}). Known: ".implode(', ', array_keys(PhotoLabel::names($kind)) ?: ['none yet']).'. Add it with upsert_photo_label.';
                }
            }
        }
        if ($problems) {
            return Response::error(implode("\n", array_unique($problems)));
        }

        foreach ($items as $item) {
            $landmarks = isset($item['landmarks'])
                ? PhotoAlignment::normalise($item['landmarks'], $item['landmarks']['image_width'], $item['landmarks']['image_height'])
                : null;
            $photos[$item['id']]->update(array_filter([
                'pose' => $item['pose'] ?? null, 'scene' => $item['scene'] ?? null, 'lighting' => $item['lighting'] ?? null, 'notes' => $item['notes'] ?? null,
                'landmarks' => $landmarks,
            ], fn ($v) => $v !== null));
        }

        return $this->json([
            'sorted' => $items->count(),
            'photos' => $photos->values()->map(fn ($p) => ['id' => $p->id, 'date' => $p->date->toDateString(), 'pose' => $p->pose, 'scene' => $p->scene, 'lighting' => $p->lighting, 'landmarks' => $p->landmarks === null ? null : count($p->landmarks)]),
            'still_unsorted' => ProgressPhoto::whereNull('pose')->count(),
        ]);
    }
}
