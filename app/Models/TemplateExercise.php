<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TemplateExercise extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['extra_set_in_intensification' => 'boolean'];
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(WorkoutTemplate::class, 'workout_template_id');
    }
}
