<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Sort newly uploaded progress photos into poses and tag the scene and lighting of each one.')]
class SortPhotos extends Prompt
{
    protected string $name = 'sort_progress_photos';

    public function handle(Request $request): Response
    {
        return Response::text(<<<'TXT'
        Sort my progress photos. I uploaded them in random order.
        1. list_progress_photos: see the unsorted count and the existing poses, scenes and lighting conditions (with descriptions).
        2. get_progress_photos with unsorted=true (8 at a time; repeat until none are left). Look at each photo.
        3. For each photo decide:
           - pose: the closest existing pose. If I'm doing a pose that isn't in the list (e.g. a lat spread or a vacuum), add it with upsert_photo_label.
           - scene: where it was taken (room, mirror, background). Reuse an existing scene if it's the same place.
           - lighting: the light (e.g. overhead downlight, window daylight, gym fluorescent, flash). The same room in different light is a different lighting condition.
           Add new scenes or lighting with upsert_photo_label and describe what identifies them, so future photos get the same tags.
        4. sort_progress_photos with every photo's pose, scene and lighting. Add a note for anything that affects comparison (pump, distance, angle).
           Include each photo's landmarks too (top of head, chin, base of neck, shoulder joints, belly button, hip joints, knees, ankles; pixel coordinates in the image as shown, with its image_width and image_height; left/right = side of the image). The app uses them to line photos up exactly in its before/after slider.
        5. Tell me what you sorted, which scene and lighting combinations exist, and which ones have photos from more than one date, so I can compare like-for-like.
        TXT);
    }
}
