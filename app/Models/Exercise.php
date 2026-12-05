<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Exercise extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'primary_muscles' => 'array', 'secondary_muscles' => 'array', 'equipment' => 'array',
            'instructions' => 'array', 'cues' => 'array', 'mistakes' => 'array', 'images' => 'array',
            'alternatives' => 'array', 'joints' => 'array',
        ];
    }

    /** True when the exercise puts load or strain on this joint (see Joints). */
    public function loadsJoint(string $joint): bool
    {
        return array_key_exists($joint, $this->joints ?? []);
    }

    public function jointNote(string $joint): ?string
    {
        return ($this->joints ?? [])[$joint] ?? null ?: null;
    }

    public function isCompound(): bool
    {
        return $this->mechanic === 'compound';
    }

    public function isTimed(): bool
    {
        return in_array($this->measure, ['time', 'duration'], true);
    }

    public function isLower(): bool
    {
        return $this->region === 'lower';
    }

    /** Weight jump for double progression: +2.5 kg upper body, +5 kg lower body. */
    public function progressionStep(): float
    {
        return $this->isLower() ? 5.0 : 2.5;
    }

    public function defaultRest(): int
    {
        if ($this->category === 'cardio' || $this->category === 'mobility') {
            return 0;
        }
        if ($this->category === 'core') {
            return config('pt.rest.core');
        }

        return $this->isCompound() ? config('pt.rest.compound') : config('pt.rest.isolation');
    }

    /** Library exercises each have an animated 3D form demo (resources/js/demo/library). */
    public function hasAnimation(): bool
    {
        return in_array($this->slug, self::librarySlugs(), true);
    }

    /** @return list<string> */
    public static function librarySlugs(): array
    {
        return once(fn () => array_column(require database_path('data/exercises.php'), 'slug'));
    }

    public function imageUrls(): array
    {
        return array_map(fn ($p) => str_starts_with($p, 'http') ? $p : asset($p), $this->images ?? []);
    }

    public function thumbUrl(): ?string
    {
        return $this->imageUrls()[1] ?? $this->imageUrls()[0] ?? null;
    }

    public function videoSearchUrl(): string
    {
        return $this->video_url ?: 'https://www.youtube.com/results?search_query='.urlencode($this->name.' proper form');
    }

    public function alternativeModels(): Collection
    {
        $slugs = $this->alternatives ?? [];

        return static::whereIn('slug', $slugs)->get()->sortBy(fn ($e) => array_search($e->slug, $slugs))->values();
    }

    public function muscleLabel(): string
    {
        return implode(', ', array_map('ucfirst', $this->primary_muscles ?? []));
    }

    public function loadLabel(): string
    {
        return match ($this->load_type) {
            'dumbbell' => 'kg / hand',
            'bodyweight' => '+kg',
            default => 'kg',
        };
    }
}
