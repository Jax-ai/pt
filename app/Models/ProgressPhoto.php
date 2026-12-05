<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * One progress photo. Pose, scene and lighting are PhotoLabel keys; pose is null until the photo is sorted
 * (bulk uploads arrive in any order and Claude sorts them).
 */
class ProgressPhoto extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => DateOnly::class, 'weight' => 'float', 'alignment' => 'array', 'landmarks' => 'array'];
    }

    /**
     * Where the photo sits in the compare frame: x and y move its centre (fractions of the frame's width and height),
     * scale and rotate (degrees) about its centre. Photos aligned this way line up with every other aligned photo.
     *
     * @return array{x: float, y: float, scale: float, rotate: float}
     */
    public function frameAlignment(): array
    {
        $saved = $this->alignment ?? [];

        return [
            'x' => (float) ($saved['x'] ?? 0),
            'y' => (float) ($saved['y'] ?? 0),
            'scale' => (float) ($saved['scale'] ?? 1),
            'rotate' => (float) ($saved['rotate'] ?? 0),
        ];
    }

    public function url(): string
    {
        return route('media.photo', ['photo' => $this->id, 'v' => $this->updated_at?->timestamp]);
    }

    public function thumbUrl(): string
    {
        return route('media.photo', ['photo' => $this->id, 'size' => 'thumb', 'v' => $this->updated_at?->timestamp]);
    }

    public function isSorted(): bool
    {
        return $this->pose !== null;
    }

    public function poseLabel(): string
    {
        return $this->pose === null ? 'Unsorted' : (PhotoLabel::names('pose')[$this->pose] ?? ucfirst(str_replace('_', ' ', $this->pose)));
    }

    /** Scene + lighting together, e.g. "bathroom|evening_downlight". Null unless both are known. */
    public function setupKey(): ?string
    {
        return $this->scene && $this->lighting ? $this->scene.'|'.$this->lighting : null;
    }

    public function setupLabel(): ?string
    {
        $parts = array_filter([
            $this->scene ? (PhotoLabel::names('scene')[$this->scene] ?? $this->scene) : null,
            $this->lighting ? (PhotoLabel::names('lighting')[$this->lighting] ?? $this->lighting) : null,
        ]);

        return $parts ? implode(' · ', $parts) : null;
    }

    /** Pose plus scene and lighting, for captions shown to people and to Claude. */
    public function describe(): string
    {
        return implode(' · ', array_filter([$this->poseLabel(), $this->setupLabel()]));
    }

    public function absolutePath(bool $thumb = false): string
    {
        return Storage::disk('local')->path($thumb && $this->thumb_path ? $this->thumb_path : $this->path);
    }
}
