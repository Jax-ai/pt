<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Rate my muscles from photos (shared in this chat or the latest progress photos) and update my 3D muscle map, then tell me what lags against my target physique.')]
class UpdateMuscleMap extends Prompt
{
    protected string $name = 'update_muscle_map';

    public function handle(Request $request): Response
    {
        return Response::text(<<<'TXT'
        Update my 3D muscle map.
        1. get_muscle_map: the 1–10 scale, my current levels and notes, my target tier and history.
        2. Photos: use the ones I've shared in this chat. If there are none, list_progress_photos and get_progress_photos for the latest date (all poses).
        3. Rate every muscle group you can actually see on the 1–10 scale (decimals are fine), with a short note on shape, fullness and what lags. Leave out muscles you can't judge – they keep their last level. Allow for lighting, pump and angle, and compare honestly with my previous levels.
        4. save_muscle_map with the ratings, the photo date, photo_ids if they're app photos, and a 2–3 sentence summary.
        5. Tell me: the biggest gaps against my target (size %), the muscles lagging in proportion, and what changed since the last snapshot.
        6. If a muscle lags clearly, suggest a specific training change (e.g. +2 sets/week of cable lateral raises via update_template) and ask before applying it. If my target tier looks wrong for my goals, suggest a better one (set_physique_target) and ask first.
        TXT);
    }
}
