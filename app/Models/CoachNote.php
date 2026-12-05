<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;

class CoachNote extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => DateOnly::class, 'meta' => 'array', 'pinned' => 'boolean'];
    }
}
