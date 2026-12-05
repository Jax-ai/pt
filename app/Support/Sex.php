<?php

namespace App\Support;

/** Biological sex, used for body-composition norms, the muscle map's physique tiers and the 3D body's proportions. */
enum Sex: string
{
    case Male = 'male';
    case Female = 'female';

    public function label(): string
    {
        return match ($this) {
            self::Male => 'Male',
            self::Female => 'Female',
        };
    }

    /** @return array<string, string> value => label */
    public static function options(): array
    {
        return collect(self::cases())->mapWithKeys(fn (self $sex) => [$sex->value => $sex->label()])->all();
    }
}
