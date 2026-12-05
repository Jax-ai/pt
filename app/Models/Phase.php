<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;

class Phase extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_date' => DateOnly::class, 'end_date' => DateOnly::class, 'is_deload' => 'boolean', 'recovery_cycle_days' => 'array'];
    }

    public function rirRange(): array
    {
        $parts = array_map('floatval', explode('-', $this->rir));

        return [$parts[0], $parts[1] ?? $parts[0]];
    }

    public function label(): string
    {
        return $this->is_deload ? 'Deload' : $this->name;
    }
}
