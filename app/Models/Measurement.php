<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;

class Measurement extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => DateOnly::class, 'waist' => 'float', 'chest' => 'float', 'arm' => 'float', 'thigh' => 'float', 'hips' => 'float'];
    }
}
