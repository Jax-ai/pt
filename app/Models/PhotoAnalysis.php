<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;

class PhotoAnalysis extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => DateOnly::class, 'compared_to' => DateOnly::class, 'photo_ids' => 'array', 'scores' => 'array', 'regions' => 'array', 'recommendations' => 'array', 'raw' => 'array'];
    }
}
