<?php

namespace App\Models;

use App\Casts\DateOnly;
use App\Models\Concerns\BelongsToAthlete;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MuscleMap extends Model
{
    use BelongsToAthlete;

    public const SOURCES = ['claude' => 'Claude', 'app' => 'AI photo analysis', 'manual' => 'Your rating'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => DateOnly::class, 'photo_ids' => 'array', 'muscles' => 'array', 'rated' => 'array'];
    }

    public function photoAnalysis(): BelongsTo
    {
        return $this->belongsTo(PhotoAnalysis::class);
    }

    /** @return array<string, float> muscle => level */
    public function levels(): array
    {
        return collect($this->muscles)->map(fn (array $m) => (float) $m['level'])->all();
    }

    /** @return array<string, string> muscle => notes */
    public function notes(): array
    {
        return collect($this->muscles)->map(fn (array $m) => $m['notes'] ?? null)->filter()->all();
    }

    public function sourceLabel(): string
    {
        return self::SOURCES[$this->source] ?? ucfirst($this->source);
    }
}
