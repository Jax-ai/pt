<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAthlete;
use App\Support\Format;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SessionExercise extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['target_weight' => 'float', 'completed_at' => 'datetime'];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(WorkoutSession::class, 'workout_session_id');
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function replacedExercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class, 'replaced_exercise_id');
    }

    public function sets(): HasMany
    {
        return $this->hasMany(SetLog::class)->orderBy('set_number');
    }

    public function prescription(): string
    {
        return Format::prescription($this->target_sets, $this->rep_min, $this->rep_max, $this->seconds, $this->minutes_min, $this->minutes_max);
    }
}
