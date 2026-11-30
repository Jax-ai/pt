<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StrengthTestAttempt extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['weight' => 'float', 'rir' => 'float', 'e1rm' => 'float'];
    }

    public function entry(): BelongsTo
    {
        return $this->belongsTo(StrengthTestEntry::class, 'strength_test_entry_id');
    }
}
