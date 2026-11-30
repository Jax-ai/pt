<?php

namespace App\Services;

use App\Models\BodyScan;
use App\Support\Format;

/**
 * Rule-based body-scan analysis. Works without any AI: compares a scan with the previous one and the baseline,
 * splits weight change into lean vs fat, and checks hydration, phase angle and the Day-100 targets.
 */
class ScanAnalyzer
{
    public function analyse(BodyScan $scan): array
    {
        $prev = BodyScan::whereDate('date', '<', $scan->date->toDateString())->orderByDesc('date')->first();
        $base = BodyScan::orderBy('date')->first();
        $insights = [];
        $flags = [];

        $ratio = $scan->ecwTbw();
        if ($ratio !== null) {
            $insights[] = ['label' => 'Water balance (ECW/TBW)', 'value' => number_format($ratio, 3),
                'text' => $ratio < 0.38 ? 'Normal (target under 0.38). Fluid balance is healthy, so the scan figures are reliable.' : 'Above 0.38: extra fluid outside the cells (inflammation, fatigue, poor sleep or sodium swings). Re-scan under strict conditions before acting on it.',
                'status' => $ratio < 0.38 ? 'good' : 'warn'];
        }
        if ($scan->phase_angle) {
            $insights[] = ['label' => 'Phase angle', 'value' => Format::kg($scan->phase_angle).'°',
                'text' => $scan->phase_angle >= 7 ? 'Strong cell health and muscle quality (target 7° or higher).' : 'Below 7°. Check recovery: sleep, total calories and training stress.',
                'status' => $scan->phase_angle >= 7 ? 'good' : 'warn'];
        }
        if ($f = $scan->ffmi()) {
            $insights[] = ['label' => 'Fat-free mass index', 'value' => Format::kg($f),
                'text' => match (true) { $f >= 22 => 'Very muscular.', $f >= 20 => 'Above average – already well developed.', $f >= 18 => 'Average.', default => 'Below average – lots of room to grow.' },
                'status' => 'info'];
        }

        $delta = function (?BodyScan $from) use ($scan) {
            if (! $from) {
                return null;
            }
            $dw = $scan->weight - $from->weight;
            $dffm = ($scan->ffm ?? 0) - ($from->ffm ?? 0);
            $dfat = ($scan->fat_mass ?? 0) - ($from->fat_mass ?? 0);
            $dsmm = ($scan->smm ?? 0) - ($from->smm ?? 0);
            $days = max(1, $from->date->diffInDays($scan->date));

            return [
                'from' => $from->date->toDateString(), 'days' => $days,
                'weight' => round($dw, 2), 'ffm' => round($dffm, 2), 'fat' => round($dfat, 2), 'smm' => round($dsmm, 2),
                'bf_pct' => round(($scan->body_fat_pct ?? 0) - ($from->body_fat_pct ?? 0), 1),
                'lean_share' => $dw > 0.2 ? round(max(0, min(1, $dffm / $dw)) * 100) : null,
                'weekly_rate' => round($dw / ($days / 7), 2),
            ];
        };

        $vsPrev = $delta($prev && $prev->id !== $scan->id ? $prev : null);
        $vsBase = $delta($base && $base->id !== $scan->id ? $base : null);

        if ($vsPrev) {
            if ($vsPrev['lean_share'] !== null) {
                $q = $vsPrev['lean_share'];
                $insights[] = ['label' => 'Quality of gain', 'value' => $q.'% lean',
                    'text' => "Of the ".Format::signed($vsPrev['weight'], 1)." kg since {$vsPrev['from']}, about {$q}% is fat-free mass. ".
                        ($q >= 60 ? 'Excellent lean bulk.' : ($q >= 40 ? 'Normal for a lean bulk.' : 'More fat than ideal – consider trimming 150 kcal.')).
                        ' (Creatine adds about 1 kg of water in muscle, which shows up as lean mass.)',
                    'status' => $q >= 40 ? 'good' : 'warn'];
            }
            if ($vsPrev['weekly_rate'] > 0.5) {
                $flags[] = 'Gaining '.$vsPrev['weekly_rate'].' kg/week – above the 0.3 kg/week target. Take away 150 kcal.';
            } elseif ($vsPrev['weekly_rate'] < 0.15 && $vsPrev['days'] >= 21) {
                $flags[] = 'Gaining only '.$vsPrev['weekly_rate'].' kg/week. Add 150 kcal (35 g carbs).';
            }
        }

        $targets = [];
        foreach (['weight' => [77, 78], 'smm' => [37.5, 38.5], 'ffm' => [65.5, 67], 'body_fat_pct' => [13, 15]] as $k => [$lo, $hi]) {
            $v = $scan->{$k};
            if ($v === null) {
                continue;
            }
            $targets[] = ['key' => $k, 'label' => BodyScan::FIELDS[$k][0], 'value' => $v, 'min' => $lo, 'max' => $hi,
                'status' => $v >= $lo && $v <= $hi ? 'hit' : ($v < $lo ? 'below' : 'above')];
        }

        return ['previous' => $vsPrev, 'baseline' => $vsBase, 'insights' => $insights, 'flags' => $flags, 'targets' => $targets];
    }
}
