<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;

class DailyLog extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => DateOnly::class, 'weight' => 'float', 'sleep_hours' => 'float', 'water_liters' => 'float', 'creatine' => 'boolean', 'period' => 'boolean'];
    }
}
