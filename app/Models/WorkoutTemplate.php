<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class WorkoutTemplate extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    public function exercises(): HasMany
    {
        return $this->hasMany(TemplateExercise::class)->orderBy('position');
    }
}
