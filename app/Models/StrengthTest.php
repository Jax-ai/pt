<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StrengthTest extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => \App\Casts\DateOnly::class, 'started_at' => 'datetime', 'finished_at' => 'datetime', 'rest_ends_at' => 'datetime', 'applied_at' => 'datetime', 'bodyweight' => 'float'];
    }

    public function entries(): HasMany
    {
        return $this->hasMany(StrengthTestEntry::class)->orderBy('position');
    }

    public function gym(): BelongsTo
    {
        return $this->belongsTo(Gym::class);
    }
}
