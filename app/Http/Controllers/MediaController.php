<?php

namespace App\Http\Controllers;

use App\Models\BodyScan;
use App\Models\ProgressPhoto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Progress photos and scan screenshots are private: served only to the logged-in user. */
class MediaController extends Controller
{
    public function photo(Request $request, ProgressPhoto $photo): BinaryFileResponse
    {
        $path = $request->query('size') === 'thumb' && $photo->thumb_path ? $photo->thumb_path : $photo->path;
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=31536000, immutable']);
    }

    public function scan(BodyScan $scan, int $index): BinaryFileResponse
    {
        $path = ($scan->screenshots ?? [])[$index] ?? null;
        abort_unless($path && Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, max-age=31536000, immutable']);
    }
}
