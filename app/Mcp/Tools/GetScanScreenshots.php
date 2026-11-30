<?php

namespace App\Mcp\Tools;

use App\Models\BodyScan;
use App\Services\ImageService;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Storage;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Description('Returns the uploaded screenshots of a body scan (Technogym / Mywellness app) as images so you can read the values. Then call record_body_scan with the numbers.')]
#[IsReadOnly]
class GetScanScreenshots extends BaseTool
{
    protected string $name = 'get_scan_screenshots';

    public function schema(JsonSchema $schema): array
    {
        return ['scan_id' => $schema->integer()->description('Scan id (default: latest scan with screenshots)')];
    }

    protected function run(Request $request): Response|ResponseFactory
    {
        $scan = $request->get('scan_id') ? BodyScan::find($request->get('scan_id'))
            : BodyScan::whereNotNull('screenshots')->where('screenshots', '!=', '[]')->orderByDesc('date')->orderByDesc('id')->first();
        if (! $scan || empty($scan->screenshots)) {
            return Response::text('No scan screenshots uploaded yet.');
        }
        $out = [Response::text("Scan {$scan->id} dated {$scan->date->toDateString()} – ".count($scan->screenshots).' screenshot(s). Values currently stored: '.json_encode(array_filter($scan->only(array_keys(BodyScan::FIELDS)), fn ($v) => $v !== null)))];
        foreach ($scan->screenshots as $path) {
            $out[] = Response::image(app(ImageService::class)->forAi(Storage::disk('local')->path($path), 1568), 'image/jpeg');
        }

        return Response::make($out);
    }
}
