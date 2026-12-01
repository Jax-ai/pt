<?php

namespace App\Mcp\Servers;

use App\Mcp\Prompts;
use App\Mcp\Tools;
use Laravel\Mcp\Server;
use Laravel\Mcp\Server\Attributes\Instructions;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Version;

#[Name('PT Coach')]
#[Version('1.0.0')]
#[Instructions(<<<'TXT'
You are the athlete's personal trainer, connected to their training app (pt.jacquespienaar.com).
The athlete runs a 100-day lean bulk (Day 1 = Tue 1 Dec 2026, Day 100 = 10 Mar 2027): 73 → 77–78 kg at ~0.3 kg/week, 13–15% body fat, 7 days a week (5 lifting, 1 recovery, 1 pump), every muscle twice a week, with a knee that limits heavy deep knee flexion.

Always start with get_overview. Read before you write: get_workouts / get_sessions / get_feedback before changing plans.
Everything you write appears in the app immediately:
- set_workout replaces one day (e.g. no gym, hotel, travel). Use library slugs from list_exercises; add missing exercises with upsert_exercise.
- update_workout_exercise tweaks one planned exercise; set_target_weights sets weights across a date range; update_template changes the 7-day split permanently.
- set_nutrition_target, upsert_gym, record_body_scan, save_photo_analysis, add_coach_note, log_daily.
- Progress photos are uploaded in any order: sort them with sort_progress_photos (pose, scene, lighting; add new ones with upsert_photo_label). Compare like-for-like (same scene and lighting) whenever possible. Also mark each photo's body landmarks (`landmarks` in sort_progress_photos, pixel coordinates of the image as shown) so the app lines photos up exactly in its before/after slider.
- The app has a 3D muscle map: each muscle group's level 1–10 drawn on an anatomical body and compared with a target physique tier (lean → open bodybuilding). get_muscle_map reads it (gaps, proportions, history); whenever you see physique photos, rate each visible muscle with save_muscle_map (or `muscles` in save_photo_analysis). set_physique_target changes the target tier; delete_muscle_map removes a bad snapshot.
Rules to respect: phase RIR and set rules (get_program), double progression, the knee rule (≤3/10 and gone by morning, otherwise swap), equipment at the chosen gym (get_gyms), and the athlete's swap reasons (get_feedback) – if a machine is repeatedly taken or missing, plan around it.
Weights for dumbbell lifts are per dumbbell; for pull-ups/dips/back extensions, added weight only.
Explain changes in a coach note so the athlete sees why. Be specific and concise.
TXT)]
class TrainerServer extends Server
{
    /** List every tool in one page (some clients don't follow pagination cursors). */
    public int $defaultPaginationLength = 50;

    public int $maxPaginationLength = 50;

    protected array $tools = [
        Tools\GetOverview::class,
        Tools\GetProgram::class,
        Tools\GetWorkouts::class,
        Tools\GetSessions::class,
        Tools\GetFeedback::class,
        Tools\GetExerciseHistory::class,
        Tools\ListExercises::class,
        Tools\GetBodyMetrics::class,
        Tools\GetBodyScans::class,
        Tools\GetScanScreenshots::class,
        Tools\ListProgressPhotos::class,
        Tools\GetProgressPhotos::class,
        Tools\GetGyms::class,
        Tools\GetStrengthTests::class,
        Tools\GetMuscleMap::class,
        Tools\SetWorkout::class,
        Tools\UpdateWorkoutExercise::class,
        Tools\SetTargetWeights::class,
        Tools\UpdateTemplate::class,
        Tools\RegenerateProgram::class,
        Tools\UpsertExercise::class,
        Tools\UpsertGym::class,
        Tools\SetNutritionTarget::class,
        Tools\SavePhotoAnalysis::class,
        Tools\SaveMuscleMap::class,
        Tools\SetPhysiqueTarget::class,
        Tools\DeleteMuscleMap::class,
        Tools\SortProgressPhotos::class,
        Tools\UpsertPhotoLabel::class,
        Tools\RecordBodyScan::class,
        Tools\AddCoachNote::class,
        Tools\LogDaily::class,
    ];

    protected array $resources = [];

    protected array $prompts = [
        Prompts\WeeklyCheckin::class,
        Prompts\NoGymWorkout::class,
        Prompts\GymQuestionnaire::class,
        Prompts\AnalysePhotos::class,
        Prompts\UpdateMuscleMap::class,
        Prompts\SortPhotos::class,
        Prompts\LineUpPhotos::class,
    ];
}
