<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * True when Claude set the target weight by hand (set_target_weights), so rebuilding the program's days keeps it
     * instead of going back to the strength-test weight.
     */
    public function up(): void
    {
        Schema::table('planned_exercises', function (Blueprint $table) {
            $table->boolean('is_coach_weight')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('planned_exercises', function (Blueprint $table) {
            $table->dropColumn('is_coach_weight');
        });
    }
};
