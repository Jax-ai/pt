<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class WorkoutSession extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'date' => \App\Casts\DateOnly::class, 'started_at' => 'datetime', 'finished_at' => 'datetime',
            'rest_started_at' => 'datetime', 'rest_ends_at' => 'datetime', 'summary' => 'array', 'bodyweight' => 'float',
        ];
    }

    public function exercises(): HasMany
    {
        return $this->hasMany(SessionExercise::class)->orderBy('position');
    }

    public function sets(): HasManyThrough
    {
        return $this->hasManyThrough(SetLog::class, SessionExercise::class);
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function plannedWorkout(): BelongsTo
    {
        return $this->belongsTo(PlannedWorkout::class);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function durationMinutes(): ?int
    {
        if (! $this->started_at) {
            return null;
        }

        return (int) round($this->started_at->diffInSeconds($this->finished_at ?? now()) / 60);
    }

    public static function active(): ?self
    {
        return static::where('status', 'active')->latest('started_at')->first();
    }
}
