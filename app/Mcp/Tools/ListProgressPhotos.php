<?php

namespace App\Mcp\Tools;

use App\Models\PhotoAnalysis;
use App\Models\PhotoLabel;
use App\Models\ProgressPhoto;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List progress-photo check-ins by date (photo ids, pose, scene, lighting, weight), the unsorted count, the poses/scenes/lighting conditions photos can be sorted into, which scene+lighting setups have photos on several dates (for like-for-like comparisons), and previous photo analyses. Then call get_progress_photos to look at them.')]
#[IsReadOnly]
class ListProgressPhotos extends BaseTool
{
    protected string $name = 'list_progress_photos';

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    protected function run(Request $request): Response
    {
        $photos = ProgressPhoto::orderBy('date')->orderBy('id')->get();

        return $this->json([
            'unsorted' => $photos->whereNull('pose')->count(),
            'without_landmarks' => $photos->whereNull('landmarks')->count(),
            'labels' => PhotoLabel::orderBy('kind')->orderBy('sort')->orderBy('name')->get()->groupBy('kind')
                ->map(fn ($g) => $g->map(fn ($l) => $l->only(['key', 'name', 'description']))->values()),
            'setups' => $photos->filter(fn ($p) => $p->setupKey())->groupBy(fn ($p) => $p->setupKey())->map(fn ($g) => [
                'scene' => $g->first()->scene, 'lighting' => $g->first()->lighting, 'label' => $g->first()->setupLabel(),
                'dates' => $g->map(fn ($p) => $p->date->toDateString())->unique()->values(), 'poses' => $g->pluck('pose')->filter()->unique()->values(),
            ])->values(),
            'check_ins' => $photos->groupBy(fn ($p) => $p->date->toDateString())
                ->map(fn ($g, $d) => ['date' => $d, 'day_number' => $this->program()->dayNumber($d), 'weight' => $g->first()->weight,
                    'photos' => $g->map(fn ($p) => array_filter(['id' => $p->id, 'pose' => $p->pose ?? 'UNSORTED', 'scene' => $p->scene, 'lighting' => $p->lighting, 'notes' => $p->notes]))->values()])->values(),
            'analyses' => PhotoAnalysis::orderBy('date')->get()->map(fn ($a) => ['id' => $a->id, 'date' => $a->date->toDateString(), 'compared_to' => $a->compared_to?->toDateString(), 'overall' => $a->scores['overall'] ?? null,
                'body_fat' => $a->body_fat_low ? $a->body_fat_low.'–'.$a->body_fat_high.'%' : null, 'summary' => $a->summary, 'source' => $a->source]),
        ]);
    }
}
