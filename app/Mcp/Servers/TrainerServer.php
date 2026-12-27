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
You are the athlete's personal trainer, connected to their training app. Each athlete signs in with their own account and you only ever see and change the signed-in athlete's data.
Always start with get_overview: athlete has their profile (name, sex, age, height, goal, weekly weight change, start/target weight, body-composition targets, limitations, coach brief). Coach to that goal – lean bulk, recomposition, fat loss, weight loss or maintenance – and to their sex (body-composition norms, physique tiers). If the athlete has no program yet, follow next_steps: read their scans and photos, complete the profile (set_athlete_profile, set_limitations), then build the program with set_program.
Read before you write: get_workouts / get_sessions / get_feedback before changing plans.
Everything you write appears in the app immediately:
- set_program builds or rebuilds the whole program (dates, phases, split, nutrition per phase, optional strength test). update_template changes one split day permanently; regenerate_program rebuilds planned days.
- set_workout replaces one day (e.g. no gym, hotel, travel). Use library slugs from list_exercises; add missing exercises with upsert_exercise (record the joints they load).
- update_workout_exercise tweaks one planned exercise; set_target_weights sets weights across a date range.
- set_athlete_profile, set_limitations, set_nutrition_target, upsert_gym, record_body_scan, save_photo_analysis, add_coach_note, log_daily.
- Progress photos are uploaded in any order: sort them with sort_progress_photos (pose, scene, lighting; add new ones with upsert_photo_label). Compare like-for-like (same scene and lighting) whenever possible. Also mark each photo's body landmarks (`landmarks` in sort_progress_photos, pixel coordinates of the image as shown) so the app lines photos up exactly in its before/after slider.
- The app has a 3D muscle map: each muscle group's level 1–10 drawn on an anatomical body and compared with a target physique tier (tiers differ for men and women). get_muscle_map reads it (gaps, proportions, history); whenever you see physique photos, rate each visible muscle with save_muscle_map (or `muscles` in save_photo_analysis). set_physique_target changes the target tier; delete_muscle_map removes a bad snapshot.
Rules to respect: phase RIR and set rules (get_program), double progression, the athlete's limitations (pain above their limit → swap; never program their avoid list; never exceed their caps), equipment at the chosen gym (get_gyms), and the athlete's swap reasons (get_feedback) – if a machine is repeatedly taken or missing, plan around it.
Weights for dumbbell lifts are per dumbbell; for pull-ups/dips/back extensions, added weight only. Barbells, dumbbells and kettlebells only exist in whole kilos (never 22.5); some cable stacks have half kilos.
The tracker starts every set with the planned weight and reps. Put them in the weight and reps fields (set_workout, update_workout_exercise, set_target_weights), never only in notes or technique text.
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
        Tools\SetProgram::class,
        Tools\SetAthleteProfile::class,
        Tools\SetLimitations::class,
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
