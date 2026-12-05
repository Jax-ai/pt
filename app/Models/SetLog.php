<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAthlete;
use App\Support\Strength;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SetLog extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['weight' => 'float', 'rir' => 'float', 'is_failure' => 'boolean', 'completed_at' => 'datetime'];
    }

    public function sessionExercise(): BelongsTo
    {
        return $this->belongsTo(SessionExercise::class);
    }

    public function e1rm(): ?float
    {
        if (! $this->weight || ! $this->reps) {
            return null;
        }

        return Strength::e1rm($this->weight, $this->reps, $this->is_failure ? 0 : ($this->rir ?? 0));
    }
}
