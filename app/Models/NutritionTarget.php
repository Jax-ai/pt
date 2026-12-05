<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;

class NutritionTarget extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_from' => DateOnly::class];
    }

    public static function forDate($date): ?self
    {
        return static::whereDate('effective_from', '<=', $date)->orderByDesc('effective_from')->orderByDesc('id')->first()
            ?? static::orderBy('effective_from')->first();
    }
}
