<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Phase extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_date' => \App\Casts\DateOnly::class, 'end_date' => \App\Casts\DateOnly::class, 'is_deload' => 'boolean'];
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
