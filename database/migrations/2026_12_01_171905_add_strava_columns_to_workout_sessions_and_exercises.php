<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Strava post state per workout, and an optional per-exercise Strava exercise_type override.
     * Strava ids are 64-bit, so they are stored as strings.
     */
    public function up(): void
    {
        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->string('strava_status')->nullable()->after('summary'); // processing | posted | failed
            $table->string('strava_upload_id')->nullable()->after('strava_status');
            $table->string('strava_activity_id')->nullable()->after('strava_upload_id');
            $table->text('strava_error')->nullable()->after('strava_activity_id');
            $table->timestamp('strava_posted_at')->nullable()->after('strava_error');
            $table->index('strava_activity_id');
        });

        Schema::table('exercises', function (Blueprint $table) {
            $table->string('strava_exercise_type')->nullable()->after('fedb_id');
        });
    }

    public function down(): void
    {
        Schema::table('exercises', function (Blueprint $table) {
            $table->dropColumn('strava_exercise_type');
        });

        Schema::table('workout_sessions', function (Blueprint $table) {
            $table->dropIndex(['strava_activity_id']);
            $table->dropColumn(['strava_status', 'strava_upload_id', 'strava_activity_id', 'strava_error', 'strava_posted_at']);
        });
    }
};
