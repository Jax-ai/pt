<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Poses, scenes and lighting conditions for progress photos become data Claude can extend, and each photo records the
 * scene and lighting it was taken in so like-for-like photos can be compared. Pose becomes nullable: bulk uploads
 * arrive unsorted and Claude assigns the pose afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('photo_labels', function (Blueprint $table) {
            $table->id();
            $table->string('kind'); // pose | scene | lighting
            $table->string('key');
            $table->string('name');
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('sort')->default(100);
            $table->timestamps();
            $table->unique(['kind', 'key']);
        });

        $now = now();
        $poses = [
            'front' => ['Front relaxed', 'Facing the camera, arms by the sides, relaxed.'],
            'side' => ['Side relaxed', 'Side-on to the camera, arms by the sides, relaxed.'],
            'back' => ['Back relaxed', 'Back to the camera, arms by the sides, relaxed.'],
            'front_flexed' => ['Front flexed', 'Facing the camera, flexing (e.g. front double biceps).'],
            'side_flexed' => ['Side flexed', 'Side-on, flexing (e.g. side chest or side triceps).'],
            'back_flexed' => ['Back flexed', 'Back to the camera, flexing (e.g. back double biceps or lat spread).'],
            'other' => ['Other', 'Anything that is not one of the standard poses.'],
        ];
        DB::table('photo_labels')->insert(collect($poses)->keys()->map(fn ($key, $i) => [
            'kind' => 'pose', 'key' => $key, 'name' => $poses[$key][0], 'description' => $poses[$key][1], 'sort' => ($i + 1) * 10, 'created_at' => $now, 'updated_at' => $now,
        ])->all());

        Schema::table('progress_photos', function (Blueprint $table) {
            $table->string('pose')->nullable()->default(null)->change();
            $table->string('scene')->nullable()->after('pose');
            $table->string('lighting')->nullable()->after('scene');
        });
    }

    public function down(): void
    {
        DB::table('progress_photos')->whereNull('pose')->update(['pose' => 'other']);
        Schema::table('progress_photos', function (Blueprint $table) {
            $table->dropColumn(['scene', 'lighting']);
            $table->string('pose')->default('front')->change();
        });
        Schema::dropIfExists('photo_labels');
    }
};
