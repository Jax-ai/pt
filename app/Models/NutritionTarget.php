<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NutritionTarget extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['effective_from' => \App\Casts\DateOnly::class];
    }

    public static function forDate($date): ?self
    {
        return static::whereDate('effective_from', '<=', $date)->orderByDesc('effective_from')->orderByDesc('id')->first()
            ?? static::orderBy('effective_from')->first();
    }
}
