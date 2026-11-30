<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Interview me about each place I train and save the equipment lists to the app.')]
class GymQuestionnaire extends Prompt
{
    protected string $name = 'gym_questionnaire';

    public function handle(Request $request): Response
    {
        return Response::text(<<<'TXT'
        Run the gym equipment questionnaire.
        1. get_gyms to see the equipment catalogue and any gyms already saved.
        2. Ask me which places I train at (main gym, others, home, travel). For each, go through the catalogue group by group (free weights, cables, upper-body machines, lower-body machines, bodyweight, cardio) with quick yes/no questions, and ask about limits that matter (dumbbell range, cable stack increments, number of benches/racks, busy times).
        3. Pay special attention to what my program needs: hack squat, leg press, chest-supported T-bar/row machine, pec deck, seated and lying leg curl, hip thrust setup, standing and seated calf, 45° back extension, cable stations.
        4. Save each place with upsert_gym (catalogue keys, equipment_notes for limits, notes for busy times).
        5. Finally, check the next 14 days of workouts against my main gym (get_workouts) and tell me which exercises need a permanent swap.
        TXT);
    }
}
