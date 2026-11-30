<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A pose, scene or lighting condition that progress photos are sorted into. Claude adds these over MCP
 * (upsert_photo_label); the description is how Claude recognises the same scene or light in later photos.
 */
class PhotoLabel extends Model
{
    public const KINDS = ['pose', 'scene', 'lighting'];

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saved(fn () => app()->forgetInstance('photo-labels'));
        static::deleted(fn () => app()->forgetInstance('photo-labels'));
    }

    /**
     * Key → name for one kind, in display order. Cached for the request and cleared when a label changes.
     *
     * @return array<string, string>
     */
    public static function names(string $kind): array
    {
        if (! app()->bound('photo-labels')) {
            app()->instance('photo-labels', self::orderBy('sort')->orderBy('name')->get()
                ->groupBy('kind')->map(fn ($labels) => $labels->pluck('name', 'key')->all())->all());
        }

        return app('photo-labels')[$kind] ?? [];
    }
}
