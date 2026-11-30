<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class ProgressPhoto extends Model
{
    public const POSES = [
        'front' => 'Front relaxed', 'side' => 'Side relaxed', 'back' => 'Back relaxed',
        'front_flexed' => 'Front flexed', 'side_flexed' => 'Side flexed', 'back_flexed' => 'Back flexed', 'other' => 'Other',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'weight' => 'float'];
    }

    public function url(): string
    {
        return route('media.photo', ['photo' => $this->id, 'v' => $this->updated_at?->timestamp]);
    }

    public function thumbUrl(): string
    {
        return route('media.photo', ['photo' => $this->id, 'size' => 'thumb', 'v' => $this->updated_at?->timestamp]);
    }

    public function poseLabel(): string
    {
        return self::POSES[$this->pose] ?? ucfirst($this->pose);
    }

    public function absolutePath(bool $thumb = false): string
    {
        return Storage::disk('local')->path($thumb && $this->thumb_path ? $this->thumb_path : $this->path);
    }
}
