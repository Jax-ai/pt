<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/** The editable athlete profile on a user: who they are and what their program is for. Shared by settings and Claude. */
final class AthleteProfile
{
    public const FIELDS = ['name', 'sex', 'birth_date', 'height_cm', 'goal', 'weekly_rate', 'start_weight', 'target_weight_min', 'target_weight_max', 'coach_brief'];

    /**
     * Validation rules, every field optional (send only what changes).
     *
     * @return array<string, mixed>
     */
    public static function rules(string $prefix = ''): array
    {
        return [
            "{$prefix}name" => ['sometimes', 'required', 'string', 'max:80'],
            "{$prefix}sex" => ['nullable', Rule::in(array_keys(Sex::options()))],
            "{$prefix}birth_date" => ['nullable', 'date', 'before:today', 'after:1920-01-01'],
            "{$prefix}height_cm" => ['nullable', 'numeric', 'between:120,230'],
            "{$prefix}goal" => ['nullable', Rule::in(array_keys(Goal::options()))],
            "{$prefix}weekly_rate" => ['nullable', 'numeric', 'between:-1.5,1'],
            "{$prefix}start_weight" => ['nullable', 'numeric', 'between:30,250'],
            "{$prefix}target_weight_min" => ['nullable', 'numeric', 'between:30,250'],
            "{$prefix}target_weight_max" => ['nullable', 'numeric', 'between:30,250'],
            "{$prefix}coach_brief" => ['nullable', 'string', 'max:10000'],
        ];
    }

    /**
     * Validated input → user attributes ('' becomes null; unknown keys dropped).
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function clean(array $input): array
    {
        $profile = collect($input)->only(self::FIELDS)
            ->map(fn ($value) => is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value)
            ->all();
        // A target range given the wrong way round is still clear.
        if (isset($profile['target_weight_min'], $profile['target_weight_max']) && $profile['target_weight_min'] > $profile['target_weight_max']) {
            [$profile['target_weight_min'], $profile['target_weight_max']] = [$profile['target_weight_max'], $profile['target_weight_min']];
        }

        return $profile;
    }
}
