<?php

namespace App\Mcp\Tools;

use App\Models\PhotoAnalysis;
use App\Models\ProgressPhoto;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('List progress-photo check-ins by date (photo ids, poses, weight on the day) and previous photo analyses. Then call get_progress_photos to look at them.')]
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
        return $this->json([
            'check_ins' => ProgressPhoto::orderBy('date')->get()->groupBy(fn ($p) => $p->date->toDateString())
                ->map(fn ($g, $d) => ['date' => $d, 'day_number' => $this->program()->dayNumber($d), 'weight' => $g->first()->weight, 'photos' => $g->map(fn ($p) => ['id' => $p->id, 'pose' => $p->pose])->values()])->values(),
            'analyses' => PhotoAnalysis::orderBy('date')->get()->map(fn ($a) => ['id' => $a->id, 'date' => $a->date->toDateString(), 'compared_to' => $a->compared_to?->toDateString(), 'overall' => $a->scores['overall'] ?? null,
                'body_fat' => $a->body_fat_low ? $a->body_fat_low.'–'.$a->body_fat_high.'%' : null, 'summary' => $a->summary, 'source' => $a->source]),
        ]);
    }
}
