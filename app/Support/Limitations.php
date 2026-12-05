<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/**
 * An athlete's injuries and limitations (User::limitations): which joint, which side, how much pain is acceptable,
 * notes for the coach, exercises to avoid and per-exercise load caps. Shared by the settings page and Claude's tools.
 */
final class Limitations
{
    /**
     * Validation rules for a list of limitations under the given key.
     *
     * @return array<string, mixed>
     */
    public static function rules(string $key = 'limitations'): array
    {
        return [
            $key => ['array', 'max:8'],
            "{$key}.*.joint" => ['required', Rule::in(array_keys(Joints::ALL))],
            "{$key}.*.side" => ['nullable', Rule::in(array_keys(Joints::SIDES))],
            "{$key}.*.pain_limit" => ['nullable', 'integer', 'between:0,10'],
            "{$key}.*.notes" => ['nullable', 'string', 'max:2000'],
            "{$key}.*.avoid" => ['nullable', 'array', 'max:50'],
            "{$key}.*.avoid.*" => ['string', 'max:120'],
            "{$key}.*.caps" => ['nullable', 'array', 'max:50'],
            "{$key}.*.caps.*" => ['numeric', 'between:0,500'],
        ];
    }

    /**
     * Validated input → the stored shape.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return list<array{joint: string, side: ?string, pain_limit: int, notes: ?string, avoid: list<string>, caps: array<string, float>}>
     */
    public static function clean(array $rows): array
    {
        return collect($rows)->map(fn (array $row) => [
            'joint' => (string) $row['joint'],
            'side' => in_array($row['side'] ?? null, ['left', 'right'], true) ? $row['side'] : null,
            'pain_limit' => isset($row['pain_limit']) && $row['pain_limit'] !== '' ? (int) $row['pain_limit'] : Joints::DEFAULT_PAIN_LIMIT,
            'notes' => trim((string) ($row['notes'] ?? '')) ?: null,
            'avoid' => array_values(array_unique(array_filter(array_map(fn ($slug) => trim((string) $slug), (array) ($row['avoid'] ?? []))))),
            'caps' => collect((array) ($row['caps'] ?? []))->filter(fn ($kg, $slug) => is_numeric($kg) && is_string($slug) && $slug !== '')
                ->map(fn ($kg) => round((float) $kg, 2))->all(),
        ])->values()->all();
    }
}
