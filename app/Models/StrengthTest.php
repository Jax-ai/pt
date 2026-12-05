<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StrengthTest extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => DateOnly::class, 'started_at' => 'datetime', 'finished_at' => 'datetime', 'rest_ends_at' => 'datetime', 'applied_at' => 'datetime', 'bodyweight' => 'float'];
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
