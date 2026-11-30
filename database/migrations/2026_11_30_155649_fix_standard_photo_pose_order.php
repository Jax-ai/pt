<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** The first photo_labels seed gave every standard pose the same sort; restore front, side, back, then flexed, then other. */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['front', 'side', 'back', 'front_flexed', 'side_flexed', 'back_flexed', 'other'] as $i => $key) {
            DB::table('photo_labels')->where('kind', 'pose')->where('key', $key)->update(['sort' => ($i + 1) * 10]);
        }
    }

    public function down(): void
    {
        // Nothing to undo: the order is the intended one.
    }
};
