<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CoachNote extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'meta' => 'array', 'pinned' => 'boolean'];
    }
}
