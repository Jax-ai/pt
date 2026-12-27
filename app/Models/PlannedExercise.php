<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAthlete;
use App\Support\Format;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PlannedExercise extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['target_weight' => 'float', 'is_coach_weight' => 'boolean'];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function workout(): BelongsTo
    {
        return $this->belongsTo(PlannedWorkout::class, 'planned_workout_id');
    }

    public function prescription(): string
    {
        return Format::prescription($this->sets, $this->rep_min, $this->rep_max, $this->seconds, $this->minutes_min, $this->minutes_max);
    }
}
