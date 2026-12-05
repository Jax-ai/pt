<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAthlete;
use App\Support\CurrentAthlete;
use Illuminate\Database\Eloquent\Model;

/**
 * A pose, scene or lighting condition that progress photos are sorted into. Claude adds these over MCP
 * (upsert_photo_label); the description is how Claude recognises the same scene or light in later photos.
 */
class PhotoLabel extends Model
{
    use BelongsToAthlete;

    public const KINDS = ['pose', 'scene', 'lighting'];

    /** The poses every athlete starts with: key => [name, description]. */
    public const STANDARD_POSES = [
        'front' => ['Front relaxed', 'Facing the camera, arms by the sides, relaxed.'],
        'side' => ['Side relaxed', 'Side-on to the camera, arms by the sides, relaxed.'],
        'back' => ['Back relaxed', 'Back to the camera, arms by the sides, relaxed.'],
        'front_flexed' => ['Front flexed', 'Facing the camera, flexing or posing (e.g. front double biceps, or a bikini / physique front pose).'],
        'side_flexed' => ['Side flexed', 'Side-on, flexing or posing (e.g. side chest, side triceps, or a glute-and-leg side pose).'],
        'back_flexed' => ['Back flexed', 'Back to the camera, flexing or posing (e.g. back double biceps, lat spread, or a glute-and-back pose).'],
        'other' => ['Other', 'Anything that is not one of the standard poses.'],
    ];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance('photo-labels'));
        static::deleted(fn () => app()->forgetInstance('photo-labels'));
    }

    /** Give a new athlete the standard poses (scenes and lighting are added as their photos come in). */
    public static function provisionStandardPoses(User $user): void
    {
        app(CurrentAthlete::class)->as($user, function (): void {
            $sort = 10;
            foreach (self::STANDARD_POSES as $key => [$name, $description]) {
                static::firstOrCreate(['kind' => 'pose', 'key' => $key], ['name' => $name, 'description' => $description, 'sort' => $sort]);
                $sort += 10;
            }
        });
    }

    /**
     * Key → name for one kind, in display order, for the current athlete. Cached for the request and cleared when a
     * label changes.
     *
     * @return array<string, string>
     */
    public static function names(string $kind): array
    {
        $cache = app()->bound('photo-labels') ? app('photo-labels') : [];
        $athlete = (int) app(CurrentAthlete::class)->id();
        if (! isset($cache[$athlete])) {
            $cache[$athlete] = self::orderBy('sort')->orderBy('name')->get()
                ->groupBy('kind')->map(fn ($labels) => $labels->pluck('name', 'key')->all())->all();
            app()->instance('photo-labels', $cache);
        }

        return $cache[$athlete][$kind] ?? [];
    }
}
