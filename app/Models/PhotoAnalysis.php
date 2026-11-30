<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PhotoAnalysis extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'compared_to' => \App\Casts\DateOnly::class, 'photo_ids' => 'array', 'scores' => 'array', 'regions' => 'array', 'recommendations' => 'array', 'raw' => 'array'];
    }
}
