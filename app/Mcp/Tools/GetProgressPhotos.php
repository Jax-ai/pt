<?php

namespace App\Mcp\Tools;

use App\Models\ProgressPhoto;
use App\Services\ImageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Returns progress photos as images with their id, pose, scene and lighting. Pass a date (all photos that day), "latest", "first", explicit photo_ids, or unsorted=true (photos still to sort, any date). Filter by poses/scene/lighting for like-for-like comparisons. Max 8 photos per call; use offset for more. Sort photos and mark their landmarks with sort_progress_photos; save analyses with save_photo_analysis.')]
#[IsReadOnly]
class GetProgressPhotos extends BaseTool
{
    protected string $name = 'get_progress_photos';

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('YYYY-MM-DD, "latest" or "first"'),
            'photo_ids' => $schema->array()->items($schema->integer())->description('Specific photo ids'),
            'poses' => $schema->array()->items($schema->string())->description('Only these pose keys (see list_progress_photos)'),
            'scene' => $schema->string()->description('Only this scene key'),
            'lighting' => $schema->string()->description('Only this lighting key'),
            'unsorted' => $schema->boolean()->description('Only photos without a pose yet (all dates unless date is given)'),
            'unmarked' => $schema->boolean()->description('Only photos without body landmarks yet (all dates unless date is given)'),
            'offset' => $schema->integer()->description('Skip this many matching photos (for paging past 8)'),
            'max_px' => $schema->integer()->description('Longest side in pixels (default 1200, max 1568)'),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $q = ProgressPhoto::query();
        if ($ids = $request->get('photo_ids')) {
            $q->whereIn('id', $ids);
        } elseif (($request->get('unsorted') || $request->get('unmarked')) && ! $request->get('date')) {
            // All dates; the filters below narrow it.
        } else {
            $d = $request->get('date') ?? 'latest';
            $date = match ($d) {
                'latest' => ProgressPhoto::max('date'), 'first' => ProgressPhoto::min('date'), default => $this->date($d)->toDateString()
            };
            if (! $date) {
                return Response::text('No progress photos yet.');
            }
            $q->whereDate('date', substr((string) $date, 0, 10));
        }
        if ($request->get('unsorted')) {
            $q->whereNull('pose');
        }
        if ($request->get('unmarked')) {
            $q->whereNull('landmarks');
        }
        if ($poses = $request->get('poses')) {
            $q->whereIn('pose', $poses);
        }
        foreach (['scene', 'lighting'] as $kind) {
            if ($value = $request->get($kind)) {
                $q->where($kind, $value);
            }
        }
        $total = (clone $q)->count();
        $offset = max(0, (int) $request->get('offset'));
        $photos = $q->orderBy('date')->orderBy('id')->offset($offset)->limit(8)->get();
        if ($photos->isEmpty()) {
            return Response::text('No photos match.');
        }
        $max = min(1568, (int) ($request->get('max_px') ?? 1200));
        $img = app(ImageService::class);
        $out = [];
        foreach ($photos as $p) {
            $jpeg = $img->forAi($p->absolutePath(), $max);
            [$w, $h] = getimagesizefromstring($jpeg) ?: [0, 0];
            $out[] = Response::text("Photo {$p->id} · {$p->date->toDateString()} (day {$this->program()->dayNumber($p->date)}) · pose: ".($p->pose ?? 'UNSORTED')
                .' · scene: '.($p->scene ?? '?').' · lighting: '.($p->lighting ?? '?').($p->weight ? " · {$p->weight} kg" : '').($p->notes ? " · {$p->notes}" : '')
                ." · image {$w}×{$h} px · landmarks: ".($p->landmarks === null ? 'NOT MARKED' : count($p->landmarks).' marked'));
            $out[] = Response::image($jpeg, 'image/jpeg');
        }
        if ($total > $offset + $photos->count()) {
            $out[] = Response::text(($total - $offset - $photos->count()).' more photos match – call again with offset='.($offset + $photos->count()).'.');
        }

        return Response::make($out);
    }
}
