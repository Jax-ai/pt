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

#[Description('Returns progress photos as images so you can analyse them. Pass a date (all poses that day), "latest", "first", or explicit photo_ids. Max 8 photos per call. After analysing, store the result with save_photo_analysis so it shows in the app.')]
#[IsReadOnly]
class GetProgressPhotos extends BaseTool
{
    protected string $name = 'get_progress_photos';

    public function schema(JsonSchema $schema): array
    {
        return [
            'date' => $schema->string()->description('YYYY-MM-DD, "latest" or "first"'),
            'photo_ids' => $schema->array()->items($schema->integer())->description('Specific photo ids'),
            'poses' => $schema->array()->items($schema->string())->description('Only these poses (front, side, back, front_flexed, side_flexed, back_flexed)'),
            'max_px' => $schema->integer()->description('Longest side in pixels (default 1200, max 1568)'),
        ];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $q = ProgressPhoto::query();
        if ($ids = $request->get('photo_ids')) {
            $q->whereIn('id', $ids);
        } else {
            $d = $request->get('date') ?? 'latest';
            $date = match ($d) { 'latest' => ProgressPhoto::max('date'), 'first' => ProgressPhoto::min('date'), default => $this->date($d)->toDateString() };
            if (! $date) {
                return Response::text('No progress photos yet.');
            }
            $q->whereDate('date', substr((string) $date, 0, 10));
        }
        if ($poses = $request->get('poses')) {
            $q->whereIn('pose', $poses);
        }
        $photos = $q->orderBy('date')->orderBy('id')->limit(8)->get();
        if ($photos->isEmpty()) {
            return Response::text('No photos match.');
        }
        $max = min(1568, (int) ($request->get('max_px') ?? 1200));
        $img = app(ImageService::class);
        $out = [];
        foreach ($photos as $p) {
            $out[] = Response::text("Photo {$p->id} · {$p->date->toDateString()} (day {$this->program()->dayNumber($p->date)}) · {$p->poseLabel()}".($p->weight ? " · {$p->weight} kg" : ''));
            $out[] = Response::image($img->forAi($p->absolutePath(), $max), 'image/jpeg');
        }

        return Response::make($out);
    }
}
