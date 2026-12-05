<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One app, several athletes. Every table that holds an athlete's data gets a user_id (existing rows belong to the
 * first account, the original athlete), per-day uniques become per-athlete, and each account gets a profile:
 * sex, goal, program dates, weight plan, body-composition targets, limitations (injuries) and strength-test protocol.
 * Pain tracking becomes joint-agnostic (knee_pain → pain) and exercises record which joints they load.
 */
return new class extends Migration
{
    /** Tables holding one athlete's data (child tables too, so every query filters on its own column). */
    private const OWNED = [
        'gyms', 'phases', 'workout_templates', 'template_exercises', 'planned_workouts', 'planned_exercises',
        'workout_sessions', 'session_exercises', 'set_logs', 'strength_tests', 'strength_test_entries', 'strength_test_attempts',
        'daily_logs', 'measurements', 'progress_photos', 'photo_analyses', 'body_scans', 'nutrition_targets', 'coach_notes',
        'muscle_maps', 'photo_labels',
    ];

    /** table => [old unique columns, new unique columns] */
    private const UNIQUES = [
        'phases' => [['key'], ['user_id', 'key']],
        'workout_templates' => [['cycle_day'], ['user_id', 'cycle_day']],
        'planned_workouts' => [['date'], ['user_id', 'date']],
        'daily_logs' => [['date'], ['user_id', 'date']],
        'measurements' => [['date'], ['user_id', 'date']],
        'photo_labels' => [['kind', 'key'], ['user_id', 'kind', 'key']],
    ];

    private const PAIN = ['daily_logs', 'workout_sessions', 'session_exercises', 'set_logs', 'strength_test_attempts'];

    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('sex')->nullable();
            $table->date('birth_date')->nullable();
            $table->decimal('height_cm', 5, 1)->nullable();
            $table->string('goal')->nullable();
            $table->date('program_start')->nullable();
            $table->unsignedSmallInteger('program_days')->nullable();
            $table->decimal('start_weight', 5, 2)->nullable();
            $table->decimal('target_weight_min', 5, 2)->nullable();
            $table->decimal('target_weight_max', 5, 2)->nullable();
            $table->decimal('weekly_rate', 4, 2)->nullable();
            $table->json('body_targets')->nullable();
            $table->json('limitations')->nullable();
            $table->json('strength_test')->nullable();
            $table->text('coach_brief')->nullable();
        });

        $firstUser = DB::table('users')->orderBy('id')->value('id');

        foreach (self::OWNED as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->foreignId('user_id')->nullable()->after('id')->constrained()->cascadeOnDelete();
            });
            if ($firstUser) {
                DB::table($name)->update(['user_id' => $firstUser]);
            }
        }
        // A fresh install has no account yet: standard poses are created for each account when it is made.
        DB::table('photo_labels')->whereNull('user_id')->delete();

        foreach (self::UNIQUES as $name => [$old, $new]) {
            Schema::table($name, function (Blueprint $table) use ($old, $new) {
                $table->dropUnique($old);
                $table->unique($new);
            });
        }

        foreach (self::PAIN as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->renameColumn('knee_pain', 'pain');
            });
        }

        Schema::table('daily_logs', function (Blueprint $table) {
            $table->boolean('period')->nullable()->after('pain');
        });

        // Cycle days that become a recovery day (bike + mobility) during a phase, e.g. [7] in the first block.
        // Calories and macros become optional: a program can be set up before its nutrition is.
        Schema::table('phases', function (Blueprint $table) {
            $table->json('recovery_cycle_days')->nullable()->after('set_mode');
            foreach (['calories', 'protein_min', 'protein_max', 'carbs', 'fat_min', 'fat_max'] as $column) {
                $table->unsignedSmallInteger($column)->nullable()->change();
            }
        });
        DB::table('phases')->whereIn('key', ['foundation', 'deload_1'])->update(['recovery_cycle_days' => json_encode([7])]);

        // Which joints an exercise loads, with a note for each: {"knee": "Shorten the range if…", "wrist": "…"}.
        Schema::table('exercises', function (Blueprint $table) {
            $table->json('joints')->nullable()->after('equipment');
        });
        foreach (DB::table('exercises')->where('knee_sensitive', true)->get(['id', 'knee_notes']) as $exercise) {
            DB::table('exercises')->where('id', $exercise->id)->update(['joints' => json_encode(['knee' => (string) $exercise->knee_notes])]);
        }
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn(['knee_sensitive', 'knee_notes']);
        });

        if ($firstUser) {
            $this->fillOriginalAthleteProfile($firstUser);
        }
    }

    /** The original athlete's 100-day lean bulk, until now in config/pt.php. */
    private function fillOriginalAthleteProfile(int $userId): void
    {
        $start = DB::table('phases')->where('user_id', $userId)->where('start_day', 1)->value('start_date');
        $days = DB::table('phases')->where('user_id', $userId)->max('end_day');

        DB::table('users')->where('id', $userId)->update([
            'sex' => 'male',
            'height_cm' => 178,
            'goal' => 'lean_bulk',
            'program_start' => $start ? substr((string) $start, 0, 10) : '2026-12-01',
            'program_days' => $days ?: 100,
            'start_weight' => 73.0,
            'target_weight_min' => 77.0,
            'target_weight_max' => 78.0,
            'weekly_rate' => 0.3,
            'body_targets' => json_encode([
                'weight' => ['now' => 73.0, 'min' => 77, 'max' => 78, 'unit' => 'kg', 'label' => 'Weight'],
                'body_fat_pct' => ['now' => 13.3, 'min' => 13, 'max' => 15, 'unit' => '%', 'label' => 'Body fat'],
                'smm' => ['now' => 36.3, 'min' => 37.5, 'max' => 38.5, 'unit' => 'kg', 'label' => 'Skeletal muscle'],
                'ffm' => ['now' => 63.3, 'min' => 65.5, 'max' => 67, 'unit' => 'kg', 'label' => 'Fat-free mass'],
                'phase_angle' => ['now' => 7, 'min' => 7, 'max' => null, 'unit' => '°', 'label' => 'Phase angle'],
                'ecw_tbw' => ['now' => 0.37, 'min' => null, 'max' => 0.38, 'unit' => '', 'label' => 'ECW / TBW'],
                'bmr' => ['now' => 1751, 'min' => 1800, 'max' => null, 'unit' => 'kcal', 'label' => 'BMR'],
            ]),
            'limitations' => json_encode([[
                'joint' => 'knee', 'side' => null, 'pain_limit' => 3,
                'notes' => 'Limits heavy deep knee flexion. Pain up to 3/10 is fine if gone by the next morning; more means swap the exercise for the week. '
                    .'Swaps: hack squat → shorter-range leg press or box squat; reverse lunge → cable pull-through; leg extension → drop it or top half only. '
                    .'No heavy free-bar back squat. 3-second lowering on squats and presses.',
                'avoid' => [], 'caps' => new stdClass,
            ]]),
            'strength_test' => json_encode(config('pt.strength_test', [])),
            'coach_brief' => '100-day lean bulk (Day 1 = Tue 1 Dec 2026, Day 100 = 10 Mar 2027): 73 → 77–78 kg at about 0.3 kg/week, 13–15% body fat, '
                ."skeletal muscle 37.5–38.5 kg. Long term: about 85 kg and physique stage prep.\n"
                ."Training: 7 days a week (5 lifting, 1 recovery, 1 pump), every muscle twice a week, double progression on every lift.\n"
                ."Cardio: two easy 30–40 min bike sessions a week (days 3 and 7) and 7–9k steps a day.\n"
                ."Meal plan: 5 meals ≈ 3,020 kcal, 190 g protein, 395 g carbs, 70 g fat; boosters of 150 kcal when calories rise.\n"
                .'Re-scan on Day 50 and Day 100 under the same conditions. Peak week: do not cut water or sodium.',
        ]);
    }

    public function down(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->boolean('knee_sensitive')->default(false);
            $table->text('knee_notes')->nullable();
        });
        foreach (DB::table('exercises')->whereNotNull('joints')->get(['id', 'joints']) as $exercise) {
            $joints = json_decode((string) $exercise->joints, true) ?: [];
            if (array_key_exists('knee', $joints)) {
                DB::table('exercises')->where('id', $exercise->id)->update(['knee_sensitive' => true, 'knee_notes' => $joints['knee'] ?: null]);
            }
        }
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn('joints');
        });

        Schema::table('phases', function (Blueprint $table) {
            $table->dropColumn('recovery_cycle_days');
        });
        Schema::table('daily_logs', function (Blueprint $table) {
            $table->dropColumn('period');
        });

        foreach (self::PAIN as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->renameColumn('pain', 'knee_pain');
            });
        }

        // Going back to one athlete: only the first account's data can stay.
        $firstUser = DB::table('users')->orderBy('id')->value('id');
        foreach (array_reverse(self::OWNED) as $name) {
            DB::table($name)->where('user_id', '!=', $firstUser)->delete();
        }

        // MySQL lets the (user_id, …) uniques stand in for the foreign keys' indexes, so the keys go first.
        foreach (self::OWNED as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['user_id']);
            });
        }

        foreach (self::UNIQUES as $name => [$old, $new]) {
            Schema::table($name, function (Blueprint $table) use ($old, $new) {
                $table->unique($old);
                $table->dropUnique($new);
            });
        }

        foreach (self::OWNED as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('user_id');
            });
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn([
                'sex', 'birth_date', 'height_cm', 'goal', 'program_start', 'program_days', 'start_weight', 'target_weight_min',
                'target_weight_max', 'weekly_rate', 'body_targets', 'limitations', 'strength_test', 'coach_brief',
            ]);
        });
    }
};
