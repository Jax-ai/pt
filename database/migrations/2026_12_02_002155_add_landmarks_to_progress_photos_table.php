<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Body landmarks Claude marks on each photo ({key: [x, y]} as fractions of the image), used to line photos up in
     * the compare slider. An empty object means Claude looked and found none; null means not marked yet.
     */
    public function up(): void
    {
        Schema::table('progress_photos', function (Blueprint $table) {
            $table->json('landmarks')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('progress_photos', function (Blueprint $table) {
            $table->dropColumn('landmarks');
        });
    }
};
