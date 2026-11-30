<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Muscle maps: per-muscle development levels (1–10) from photo analysis or manual rating, shown on the 3D body.
     */
    public function up(): void
    {
        Schema::create('muscle_maps', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            $table->string('source')->default('claude'); // claude (MCP) | app (API) | manual
            $table->string('model')->nullable();
            $table->foreignId('photo_analysis_id')->nullable()->constrained('photo_analyses')->nullOnDelete();
            $table->json('photo_ids')->nullable();
            $table->json('muscles');          // {muscle: {level, notes?, confidence?}} – always the full set
            $table->json('rated')->nullable(); // muscles rated in this snapshot (the rest carried forward)
            $table->text('summary')->nullable();
            $table->timestamps();
            $table->index('date');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('physique_target')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('physique_target');
        });
        Schema::dropIfExists('muscle_maps');
    }
};
