<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DailyLog extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'weight' => 'float', 'sleep_hours' => 'float', 'water_liters' => 'float', 'creatine' => 'boolean'];
    }
}
