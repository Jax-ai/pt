<?php

namespace App\Models;

use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StrengthTestEntry extends Model
{
    use BelongsToAthlete;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_amrap' => 'boolean', 'best_e1rm' => 'float'];
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(StrengthTest::class, 'strength_test_id');
    }

    public function exercise(): BelongsTo
    {
        return $this->belongsTo(Exercise::class);
    }

    public function attempts(): HasMany
    {
        return $this->hasMany(StrengthTestAttempt::class)->orderBy('attempt');
    }
}
