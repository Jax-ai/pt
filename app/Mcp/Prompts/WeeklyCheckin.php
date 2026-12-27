<?php

namespace App\Mcp\Prompts;

use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Prompt;

#[Description('Weekly check-in: review the week, apply the calorie rule for the athlete\'s goal, progress weights, adjust next week, and post a coach note.')]
class WeeklyCheckin extends Prompt
{
    protected string $name = 'weekly_checkin';

    public function handle(Request $request): Response
    {
        return Response::text(<<<'TXT'
        Run my weekly check-in:
        1. get_overview (my goal, weight plan and limitations are under athlete), then get_body_metrics (28 days), get_sessions (last 7 days, with sets) and get_feedback (7 days).
        2. Calories: apply the weekly calorie rule for my goal (get_program rules.calories) to the weekly average weight. If a change is due, call set_nutrition_target from today with the reason.
        3. Training: for every loaded lift planned next week (get_workouts), apply double progression (get_exercise_history suggestion) and save the weight with set_target_weights, never above a cap in my limitations. The tracker starts with exactly those weights, so don't leave any out or on an old weight. Note any lift that failed below the range twice.
        4. Check the warning signs (waist, strength flat 2 weeks, sleep < 6 h, joint pain above my limit) and adjust the next 7 days with update_workout_exercise / set_workout where needed – respecting my limitations and the equipment at my gyms (get_gyms).
        5. Post a weekly_review coach note (add_coach_note): wins, numbers, what changes next week and why. Keep it short and specific.
        TXT);
    }
}
