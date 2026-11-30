<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Monday weekly check-in: review the week, apply the calorie rule, progress weights, adjust next week, and post a coach note.')]
class WeeklyCheckin extends Prompt
{
    protected string $name = 'weekly_checkin';

    public function handle(Request $request): Response
    {
        return Response::text(<<<'TXT'
        Run my weekly check-in for the 100-day program:
        1. get_overview, then get_body_metrics (28 days), get_sessions (last 7 days, with sets) and get_feedback (7 days).
        2. Calories: apply the Monday rule to the weekly average weight. If a change is due, call set_nutrition_target from today with the reason.
        3. Training: for each main lift, apply double progression to next week's planned weights (set_target_weights). Note any lift that failed below the range twice.
        4. Check the warning signs (waist, strength flat 2 weeks, sleep < 6 h, knee > 3/10) and adjust the next 7 days with update_workout_exercise / set_workout where needed – respecting the knee swaps and equipment at my gyms (get_gyms).
        5. Post a weekly_review coach note (add_coach_note): wins, numbers, what changes next week and why. Keep it short and specific.
        TXT);
    }
}
