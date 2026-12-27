<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;
use Laravel\Mcp\Server\Prompts\Argument;

#[Description('Build today\'s workout for whatever equipment is available (home, hotel, outdoors) and push it to the app.')]
class NoGymWorkout extends Prompt
{
    protected string $name = 'no_gym_workout';

    public function arguments(): array
    {
        return [new Argument('equipment', 'What equipment you have (e.g. "dumbbells 5–20 kg, bench, bands")', required: true)];
    }

    public function handle(Request $request): Response
    {
        $eq = $request->get('equipment');

        return Response::text(<<<TXT
        I can't get to my gym today. Equipment available: {$eq}.
        1. get_overview to see today's planned session, the phase (RIR, set rules) and which muscles were trained recently.
        2. list_exercises (filter by equipment) to pick library exercises. If something essential is missing, add it with upsert_exercise (with clear instructions and cues).
        3. Build a session that hits the same muscles and intent as today's plan, matched to the phase's RIR and set counts, respecting my limitations (get_overview athlete.limitations: skip avoided lifts, go easy on limited joints), using higher reps / slower tempo / myo-reps to compensate for lighter loads.
        4. Give every loaded lift a weight I actually have in that list, and reps, in the weight and reps fields (get_exercise_history shows what I can lift).
        5. Save it with set_workout for today, with notes explaining the swaps. If I have this setup often, offer to save it as a gym with upsert_gym.
        TXT);
    }
}
