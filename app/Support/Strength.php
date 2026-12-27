<?php

namespace App\Support;

/**
 * The program's strength maths.
 *   e1RM = weight × (1 + (reps + RIR) / 30)
 *   working weight = e1RM ÷ (1 + (target reps + target RIR) / 30), rounded down to the exercise's load step
 */
class Strength
{
    public static function e1rm(float $weight, int $reps, float $rir = 0): float
    {
        return round($weight * (1 + ($reps + $rir) / 30), 1);
    }

    public static function workingWeight(float $e1rm, float $reps, float $rir, float $step = 2.5): float
    {
        $w = $e1rm / (1 + ($reps + $rir) / 30);

        return self::roundDown($w, $step);
    }

    public static function roundDown(float $w, float $step = 2.5): float
    {
        return max(0, floor(($w + 1e-9) / $step) * $step);
    }

    public static function roundNearest(float $w, float $step = 2.5): float
    {
        return max(0, round($w / $step) * $step);
    }

    /** "2-3" → [2, 3] */
    public static function rirRange(?string $rir): array
    {
        if ($rir === null || $rir === '') {
            return [2, 2];
        }
        $p = array_map('floatval', preg_split('/[-–]/', $rir));

        return [$p[0], $p[1] ?? $p[0]];
    }
}
