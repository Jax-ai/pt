<?php

namespace App\Support;

use App\Models\User;

/** Why an exercise was swapped or skipped: the general reasons plus "pain above my limit" for each limited joint. */
final class SwapReasons
{
    /** @return array<string, string> key => label */
    public static function options(?User $athlete): array
    {
        $reasons = config('pt.replacement_reasons');
        if (! $athlete) {
            return $reasons;
        }
        $joints = [];
        foreach ($athlete->limitationList() as $limitation) {
            $joints[$limitation['joint']] ??= $limitation['label'].' pain above '.$limitation['pain_limit'].'/10';
        }

        // Joint pain sits with the other pain reasons, before time / preference / other.
        $position = array_search('injury', array_keys($reasons), true);
        $position = $position === false ? count($reasons) : $position + 1;

        return array_slice($reasons, 0, $position, true) + $joints + array_slice($reasons, $position, null, true);
    }

    public static function label(?string $key): ?string
    {
        if ($key === null) {
            return null;
        }

        return config('pt.replacement_reasons')[$key] ?? (Joints::isKnown($key) ? Joints::label($key).' pain' : $key);
    }
}
