<?php

namespace App\Support;

class Format
{
    public static function prescription(?int $sets, ?int $repMin, ?int $repMax, ?int $seconds = null, ?int $minMin = null, ?int $minMax = null): string
    {
        $sets = $sets ?: 1;
        if ($minMin) {
            $m = $minMax && $minMax !== $minMin ? "{$minMin}–{$minMax}" : (string) $minMin;

            return ($sets > 1 ? "{$sets} × " : '')."{$m} min";
        }
        if ($seconds) {
            return "{$sets} × {$seconds} s";
        }
        if ($repMin === null) {
            return "{$sets} sets";
        }
        $r = $repMax && $repMax !== $repMin ? "{$repMin}–{$repMax}" : (string) $repMin;

        return "{$sets} × {$r}";
    }

    public static function kg(?float $w): string
    {
        if ($w === null) {
            return '–';
        }

        return rtrim(rtrim(number_format($w, 2, '.', ''), '0'), '.');
    }

    public static function duration(int $seconds): string
    {
        $h = intdiv($seconds, 3600);
        $m = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return $h ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
    }

    public static function signed(?float $v, int $dp = 1): string
    {
        if ($v === null) {
            return '–';
        }

        return ($v > 0 ? '+' : '').number_format($v, $dp);
    }
}
