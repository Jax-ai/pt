<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Mark body landmarks on progress photos so the app lines them up exactly in its before/after slider.')]
class LineUpPhotos extends Prompt
{
    protected string $name = 'line_up_progress_photos';

    public function handle(Request $request): Response
    {
        return Response::text(<<<'TXT'
        Line up my progress photos so the bodies overlap exactly in the app's before/after slider.
        1. get_progress_photos with unmarked=true and max_px=1568 (8 at a time; repeat until none are left). Each photo's caption gives the image size in pixels.
        2. On each photo, find the skeletal landmarks: top of the head, chin, base of the neck, both shoulder joints, belly button, both hip joints, both knees, both ankles. left/right mean the side of the IMAGE, not my own side. Put each point on the exact pixel of the landmark, not on clothing or the edge of a muscle, and leave out anything you can't see.
        3. sort_progress_photos with each photo's id and landmarks (pixel coordinates plus image_width and image_height exactly as shown). Also fill in the pose, scene and lighting for any photo that is still unsorted.
        4. Tell me which photos you marked and any that show too little of the body to line up.
        TXT);
    }
}
