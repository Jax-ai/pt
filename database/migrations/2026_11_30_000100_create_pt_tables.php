<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gyms', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('location')->nullable();
            $t->string('kind')->default('gym'); // gym | home | hotel | outdoor
            $t->json('equipment')->nullable();   // list of equipment keys (config/pt.php) or free text
            $t->json('equipment_notes')->nullable(); // key => note (e.g. "dumbbells up to 30 kg")
            $t->text('notes')->nullable();
            $t->timestamp('last_used_at')->nullable();
            $t->timestamps();
        });

        Schema::create('exercises', function (Blueprint $t) {
            $t->id();
            $t->string('slug')->unique();
            $t->string('name');
            $t->string('category')->default('strength'); // strength | cardio | mobility | core
            $t->string('mechanic')->default('compound'); // compound | isolation
            $t->string('region')->default('upper');      // upper | lower | core | full
            $t->string('load_type')->default('machine'); // barbell | dumbbell | machine | cable | bodyweight | time
            $t->string('measure')->default('reps');      // reps | time (seconds per set) | duration (minutes)
            $t->json('primary_muscles')->nullable();
            $t->json('secondary_muscles')->nullable();
            $t->json('equipment')->nullable();
            $t->boolean('knee_sensitive')->default(false);
            $t->json('instructions')->nullable();
            $t->json('cues')->nullable();
            $t->json('mistakes')->nullable();
            $t->text('knee_notes')->nullable();
            $t->text('safety')->nullable();
            $t->string('weight_note')->nullable();
            $t->json('images')->nullable();
            $t->string('video_url')->nullable();
            $t->json('alternatives')->nullable();
            $t->string('source')->default('library'); // library | claude | user
            $t->string('fedb_id')->nullable();
            $t->timestamps();
        });

        Schema::create('phases', function (Blueprint $t) {
            $t->id();
            $t->string('key')->unique();
            $t->string('name');
            $t->unsignedSmallInteger('start_day');
            $t->unsignedSmallInteger('end_day');
            $t->date('start_date');
            $t->date('end_date');
            $t->string('rir');
            $t->string('set_mode');
            $t->boolean('is_deload')->default(false);
            $t->string('focus')->nullable();
            $t->text('notes')->nullable();
            $t->unsignedSmallInteger('calories');
            $t->unsignedSmallInteger('protein_min');
            $t->unsignedSmallInteger('protein_max');
            $t->unsignedSmallInteger('carbs');
            $t->unsignedSmallInteger('fat_min');
            $t->unsignedSmallInteger('fat_max');
            $t->timestamps();
        });

        Schema::create('workout_templates', function (Blueprint $t) {
            $t->id();
            $t->unsignedTinyInteger('cycle_day')->unique();
            $t->string('weekday');
            $t->string('name');
            $t->string('type')->default('lift');
            $t->string('focus')->nullable();
            $t->string('duration')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('template_exercises', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workout_template_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exercise_id')->constrained();
            $t->unsignedTinyInteger('position');
            $t->unsignedTinyInteger('sets');
            $t->unsignedSmallInteger('rep_min')->nullable();
            $t->unsignedSmallInteger('rep_max')->nullable();
            $t->unsignedSmallInteger('seconds')->nullable();
            $t->unsignedSmallInteger('minutes_min')->nullable();
            $t->unsignedSmallInteger('minutes_max')->nullable();
            $t->string('superset')->nullable();
            $t->boolean('extra_set_in_intensification')->default(false);
            $t->string('note')->nullable();
            $t->timestamps();
        });

        Schema::create('planned_workouts', function (Blueprint $t) {
            $t->id();
            $t->date('date')->unique();
            $t->unsignedSmallInteger('day_number')->nullable();
            $t->unsignedTinyInteger('cycle_day')->nullable();
            $t->foreignId('phase_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('workout_template_id')->nullable()->constrained()->nullOnDelete();
            $t->string('title');
            $t->string('type')->default('lift'); // lift | recovery | pump | rest | test | scan | custom
            $t->string('focus')->nullable();
            $t->string('duration')->nullable();
            $t->text('notes')->nullable();
            $t->string('source')->default('program'); // program | claude | user
            $t->boolean('is_custom')->default(false);   // protected from regeneration
            $t->foreignId('gym_id')->nullable()->constrained()->nullOnDelete(); // built for this location
            $t->timestamps();
        });

        Schema::create('planned_exercises', function (Blueprint $t) {
            $t->id();
            $t->foreignId('planned_workout_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exercise_id')->constrained();
            $t->unsignedTinyInteger('position');
            $t->unsignedTinyInteger('sets');
            $t->unsignedSmallInteger('rep_min')->nullable();
            $t->unsignedSmallInteger('rep_max')->nullable();
            $t->unsignedSmallInteger('seconds')->nullable();
            $t->unsignedSmallInteger('minutes_min')->nullable();
            $t->unsignedSmallInteger('minutes_max')->nullable();
            $t->string('target_rir')->nullable();
            $t->decimal('target_weight', 6, 2)->nullable();
            $t->unsignedSmallInteger('rest_seconds')->nullable();
            $t->string('superset')->nullable();
            $t->string('technique')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('workout_sessions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('planned_workout_id')->nullable()->constrained()->nullOnDelete();
            $t->date('date');
            $t->string('title');
            $t->foreignId('gym_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('bodyweight', 5, 2)->nullable();
            $t->string('status')->default('active'); // active | completed | abandoned
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedBigInteger('current_session_exercise_id')->nullable();
            $t->timestamp('rest_started_at')->nullable();
            $t->timestamp('rest_ends_at')->nullable();
            $t->unsignedTinyInteger('rating')->nullable();  // session RPE / how it went 1-5
            $t->unsignedTinyInteger('energy')->nullable();  // 1-5
            $t->unsignedTinyInteger('knee_pain')->nullable(); // 0-10 overall
            $t->text('notes')->nullable();
            $t->json('summary')->nullable();
            $t->timestamps();
            $t->index(['status', 'date']);
        });

        Schema::create('session_exercises', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workout_session_id')->constrained()->cascadeOnDelete();
            $t->foreignId('planned_exercise_id')->nullable()->constrained()->nullOnDelete();
            $t->foreignId('exercise_id')->constrained();
            $t->unsignedTinyInteger('position');
            $t->string('status')->default('pending'); // pending | done | skipped
            $t->unsignedTinyInteger('target_sets');
            $t->unsignedSmallInteger('rep_min')->nullable();
            $t->unsignedSmallInteger('rep_max')->nullable();
            $t->unsignedSmallInteger('seconds')->nullable();
            $t->unsignedSmallInteger('minutes_min')->nullable();
            $t->unsignedSmallInteger('minutes_max')->nullable();
            $t->string('target_rir')->nullable();
            $t->decimal('target_weight', 6, 2)->nullable();
            $t->unsignedSmallInteger('rest_seconds')->nullable();
            $t->string('superset')->nullable();
            $t->string('technique')->nullable();
            $t->text('plan_notes')->nullable();
            $t->foreignId('replaced_exercise_id')->nullable()->constrained('exercises')->nullOnDelete();
            $t->string('replacement_reason')->nullable();
            $t->text('replacement_notes')->nullable();
            $t->string('skip_reason')->nullable();
            $t->unsignedTinyInteger('knee_pain')->nullable();
            $t->text('feedback')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
        });

        Schema::create('set_logs', function (Blueprint $t) {
            $t->id();
            $t->foreignId('session_exercise_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('set_number');
            $t->decimal('weight', 6, 2)->nullable();
            $t->unsignedSmallInteger('reps')->nullable();
            $t->unsignedSmallInteger('duration_seconds')->nullable();
            $t->decimal('rir', 3, 1)->nullable();
            $t->boolean('is_failure')->default(false);
            $t->string('technique')->nullable(); // drop | myo
            $t->unsignedTinyInteger('knee_pain')->nullable();
            $t->string('notes')->nullable();
            $t->timestamp('completed_at')->nullable();
            $t->timestamps();
            $t->unique(['session_exercise_id', 'set_number']);
        });

        Schema::create('strength_tests', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->foreignId('gym_id')->nullable()->constrained()->nullOnDelete();
            $t->decimal('bodyweight', 5, 2)->nullable();
            $t->string('status')->default('active');
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->unsignedBigInteger('current_entry_id')->nullable();
            $t->timestamp('rest_ends_at')->nullable();
            $t->timestamp('applied_at')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('strength_test_entries', function (Blueprint $t) {
            $t->id();
            $t->foreignId('strength_test_id')->constrained()->cascadeOnDelete();
            $t->foreignId('exercise_id')->constrained();
            $t->unsignedTinyInteger('position');
            $t->string('target_reps');
            $t->unsignedSmallInteger('rep_min')->nullable();
            $t->unsignedSmallInteger('rep_max')->nullable();
            $t->boolean('is_amrap')->default(false);
            $t->unsignedSmallInteger('rest_seconds')->default(180);
            $t->string('status')->default('pending'); // pending | done | skipped
            $t->string('machine')->nullable();
            $t->string('note')->nullable();
            $t->text('notes')->nullable();
            $t->decimal('best_e1rm', 7, 2)->nullable();
            $t->timestamps();
        });

        Schema::create('strength_test_attempts', function (Blueprint $t) {
            $t->id();
            $t->foreignId('strength_test_entry_id')->constrained()->cascadeOnDelete();
            $t->unsignedTinyInteger('attempt');
            $t->decimal('weight', 6, 2)->nullable();
            $t->unsignedSmallInteger('reps')->nullable();
            $t->decimal('rir', 3, 1)->nullable();
            $t->unsignedTinyInteger('knee_pain')->nullable();
            $t->decimal('e1rm', 7, 2)->nullable();
            $t->timestamps();
        });

        Schema::create('daily_logs', function (Blueprint $t) {
            $t->id();
            $t->date('date')->unique();
            $t->decimal('weight', 5, 2)->nullable();
            $t->decimal('sleep_hours', 4, 1)->nullable();
            $t->decimal('water_liters', 4, 1)->nullable();
            $t->unsignedInteger('steps')->nullable();
            $t->unsignedSmallInteger('calories')->nullable();
            $t->unsignedSmallInteger('protein_g')->nullable();
            $t->unsignedTinyInteger('energy')->nullable();   // 1-5
            $t->unsignedTinyInteger('soreness')->nullable(); // 1-5
            $t->unsignedTinyInteger('knee_pain')->nullable(); // 0-10
            $t->boolean('creatine')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('measurements', function (Blueprint $t) {
            $t->id();
            $t->date('date')->unique();
            $t->decimal('waist', 5, 1)->nullable();
            $t->decimal('chest', 5, 1)->nullable();
            $t->decimal('arm', 5, 1)->nullable();
            $t->decimal('thigh', 5, 1)->nullable();
            $t->decimal('hips', 5, 1)->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('progress_photos', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->string('pose')->default('front'); // front | side | back | front_flexed | side_flexed | back_flexed | other
            $t->string('path');
            $t->string('thumb_path')->nullable();
            $t->unsignedSmallInteger('width')->nullable();
            $t->unsignedSmallInteger('height')->nullable();
            $t->decimal('weight', 5, 2)->nullable();
            $t->string('notes')->nullable();
            $t->timestamps();
            $t->index('date');
        });

        Schema::create('photo_analyses', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->json('photo_ids')->nullable();
            $t->date('compared_to')->nullable();
            $t->string('source')->default('claude'); // claude (MCP) | app (API)
            $t->string('model')->nullable();
            $t->text('summary');
            $t->json('scores')->nullable();
            $t->json('regions')->nullable();
            $t->json('recommendations')->nullable();
            $t->decimal('body_fat_low', 4, 1)->nullable();
            $t->decimal('body_fat_high', 4, 1)->nullable();
            $t->json('raw')->nullable();
            $t->timestamps();
        });

        Schema::create('body_scans', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->string('source')->default('technogym');
            $t->unsignedTinyInteger('score')->nullable();
            $t->decimal('weight', 5, 2)->nullable();
            $t->decimal('bmi', 4, 1)->nullable();
            $t->decimal('body_fat_pct', 4, 1)->nullable();
            $t->decimal('fat_mass', 5, 2)->nullable();
            $t->decimal('smm', 5, 2)->nullable();
            $t->decimal('smm_pct', 4, 1)->nullable();
            $t->decimal('tbw', 5, 2)->nullable();
            $t->decimal('tbw_pct', 4, 1)->nullable();
            $t->decimal('ffm', 5, 2)->nullable();
            $t->decimal('ffm_pct', 4, 1)->nullable();
            $t->decimal('slm', 5, 2)->nullable();
            $t->decimal('slm_pct', 4, 1)->nullable();
            $t->decimal('ecw', 5, 2)->nullable();
            $t->decimal('ecw_pct', 5, 2)->nullable();
            $t->decimal('icw', 5, 2)->nullable();
            $t->decimal('icw_pct', 5, 2)->nullable();
            $t->decimal('phase_angle', 4, 1)->nullable();
            $t->decimal('bmc', 4, 2)->nullable();
            $t->decimal('bmc_pct', 4, 2)->nullable();
            $t->unsignedSmallInteger('bmr')->nullable();
            $t->decimal('visceral_fat', 4, 1)->nullable();
            $t->json('segmental')->nullable();
            $t->json('screenshots')->nullable();
            $t->text('analysis')->nullable();
            $t->json('analysis_data')->nullable();
            $t->text('notes')->nullable();
            $t->timestamps();
        });

        Schema::create('nutrition_targets', function (Blueprint $t) {
            $t->id();
            $t->date('effective_from');
            $t->unsignedSmallInteger('calories');
            $t->unsignedSmallInteger('protein_min');
            $t->unsignedSmallInteger('protein_max');
            $t->unsignedSmallInteger('carbs');
            $t->unsignedSmallInteger('fat_min');
            $t->unsignedSmallInteger('fat_max');
            $t->string('reason')->nullable();
            $t->string('source')->default('program');
            $t->timestamps();
        });

        Schema::create('coach_notes', function (Blueprint $t) {
            $t->id();
            $t->date('date');
            $t->string('author')->default('claude'); // claude | user | system
            $t->string('type')->default('note');     // note | program_change | analysis | weekly_review | feedback
            $t->string('title');
            $t->text('body');
            $t->json('meta')->nullable();
            $t->boolean('pinned')->default(false);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['coach_notes', 'nutrition_targets', 'body_scans', 'photo_analyses', 'progress_photos', 'measurements', 'daily_logs',
            'strength_test_attempts', 'strength_test_entries', 'strength_tests', 'set_logs', 'session_exercises', 'workout_sessions',
            'planned_exercises', 'planned_workouts', 'template_exercises', 'workout_templates', 'phases', 'exercises', 'gyms'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
