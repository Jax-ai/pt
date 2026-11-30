<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlannedWorkout extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'is_custom' => 'boolean'];
    }

    public function exercises(): HasMany
    {
        return $this->hasMany(PlannedExercise::class)->orderBy('position');
    }

    public function phase(): BelongsTo
    {
        return $this->belongsTo(Phase::class);
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class);
    }

    public function isTrainable(): bool
    {
        return $this->exercises()->exists();
    }

    public function typeLabel(): string
    {
        return match ($this->type) {
            'lift' => 'Lifting',
            'recovery' => 'Recovery',
            'pump' => 'Pump',
            'rest' => 'Rest',
            'test' => 'Strength test',
            'scan' => 'Scan day',
            default => 'Custom',
        };
    }
}
