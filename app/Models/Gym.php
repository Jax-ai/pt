<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Gym extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['equipment' => 'array', 'equipment_notes' => 'array', 'last_used_at' => 'datetime'];
    }

    public function sessions(): HasMany
    {
        return $this->hasMany(WorkoutSession::class);
    }

    public function has(string $key): bool
    {
        return in_array($key, $this->equipment ?? [], true);
    }

    /** True when every piece of equipment the exercise needs is here (unknown gyms with no list count as "everything"). */
    public function supports(Exercise $exercise): bool
    {
        if (empty($this->equipment)) {
            return true;
        }
        foreach ($exercise->equipment ?? [] as $key) {
            if (! $this->has($key)) {
                return false;
            }
        }

        return true;
    }

    public function missingFor(Exercise $exercise): array
    {
        if (empty($this->equipment)) {
            return [];
        }

        return array_values(array_filter($exercise->equipment ?? [], fn ($k) => ! $this->has($k)));
    }
}
