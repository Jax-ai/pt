<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * How each photo is moved, scaled and rotated in the compare frame, so photos taken at different distances and
     * angles line up: {x, y, scale, rotate}.
     */
    public function up(): void
    {
        Schema::table('progress_photos', function (Blueprint $table) {
            $table->json('alignment')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('progress_photos', function (Blueprint $table) {
            $table->dropColumn('alignment');
        });
    }
};
