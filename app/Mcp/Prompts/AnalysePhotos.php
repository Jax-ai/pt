<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Analyse the latest progress photos against the first set, save the analysis, update the 3D muscle map, and adjust the program if needed.')]
class AnalysePhotos extends Prompt
{
    protected string $name = 'analyse_progress_photos';

    public function handle(Request $request): Response
    {
        return Response::text(<<<'TXT'
        Analyse my progress photos.
        1. list_progress_photos. If any photos are unsorted, sort them first (get_progress_photos unsorted=true → sort_progress_photos).
        2. Pick the comparison like-for-like: the same pose in the same scene and lighting (see "setups"), earliest date vs latest. Use get_progress_photos with poses/scene/lighting filters. Only fall back to a different scene or lighting when there is no match, and say so.
        3. Assess as an honest physique coach, in the light of my goal and sex (get_overview athlete): per region (shoulders, chest, arms, back, core, legs, glutes) score 1–10 and change vs baseline; a visual body-fat range; symmetry; posture; and photo-condition differences (lighting, pump, distance, water retention) so they're not mistaken for change.
        4. Cross-check with get_body_metrics and get_body_scans (weight trend, scan lean/fat split).
        5. save_photo_analysis with the result (photo_ids, compared_to, summary, scores, regions, strengths, focus areas, concrete actions). Also pass `muscles`: every visible muscle group rated on the 1–10 scale from get_muscle_map – this updates my 3D muscle map.
        6. Tell me which muscles lag most against my target physique (get_muscle_map). If a lagging area needs more work, propose a specific change (e.g. +2 sets/week for side delts via update_template) and ask me before applying it.
        TXT);
    }
}
