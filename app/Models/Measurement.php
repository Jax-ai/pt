<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Measurement extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'waist' => 'float', 'chest' => 'float', 'arm' => 'float', 'thigh' => 'float', 'hips' => 'float'];
    }
}
