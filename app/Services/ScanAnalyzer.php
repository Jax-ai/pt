<?php

namespace App\Services;

use App\Models\BodyScan;
use App\Models\User;
use App\Support\CurrentAthlete;
use App\Support\Format;

/**
 * Rule-based body-scan analysis. Works without any AI: compares a scan with the previous one and the baseline,
 * splits weight change into lean vs fat, and checks hydration, phase angle and the athlete's targets. Norms follow
 * the athlete's sex and the reading of a weight change follows their goal (gaining vs losing).
 */
class ScanAnalyzer
{
    public function analyse(BodyScan $scan): array
    {
        $athlete = app(CurrentAthlete::class)->require();
        $female = $athlete->isFemale();
        $direction = $athlete->goalEnum()->direction();
        $prev = BodyScan::whereDate('date', '<', $scan->date->toDateString())->orderByDesc('date')->first();
        $base = BodyScan::orderBy('date')->first();
        $insights = [];
        $flags = [];

        $ratio = $scan->ecwTbw();
        if ($ratio !== null) {
            $insights[] = ['label' => 'Water balance (ECW/TBW)', 'value' => number_format($ratio, 3),
                'text' => $ratio < 0.38 ? 'Normal (target under 0.38). Fluid balance is healthy, so the scan figures are reliable.' : 'Above 0.38: extra fluid outside the cells (inflammation, fatigue, poor sleep or sodium swings'.($female ? ', or the days around a period' : '').'). Re-scan under strict conditions before acting on it.',
                'status' => $ratio < 0.38 ? 'good' : 'warn'];
        }
        if ($scan->phase_angle) {
            $goodAngle = $female ? 6.0 : 7.0;
            $insights[] = ['label' => 'Phase angle', 'value' => Format::kg($scan->phase_angle).'°',
                'text' => $scan->phase_angle >= $goodAngle ? 'Strong cell health and muscle quality (target '.Format::kg($goodAngle).'° or higher).' : 'Below '.Format::kg($goodAngle).'°. Check recovery: sleep, total calories and training stress.',
                'status' => $scan->phase_angle >= $goodAngle ? 'good' : 'warn'];
        }
        if ($f = $scan->ffmi()) {
            $insights[] = ['label' => 'Fat-free mass index', 'value' => Format::kg($f), 'text' => $this->ffmiText($f, $female), 'status' => 'info'];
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
                'fat_share' => $dw < -0.2 ? round(max(0, min(1, $dfat / $dw)) * 100) : null,
                'weekly_rate' => round($dw / ($days / 7), 2),
            ];
        };

        $vsPrev = $delta($prev && $prev->id !== $scan->id ? $prev : null);
        $vsBase = $delta($base && $base->id !== $scan->id ? $base : null);

        if ($vsPrev) {
            if ($vsPrev['lean_share'] !== null && $direction >= 0) {
                $q = $vsPrev['lean_share'];
                $insights[] = ['label' => 'Quality of gain', 'value' => $q.'% lean',
                    'text' => 'Of the '.Format::signed($vsPrev['weight'], 1)." kg since {$vsPrev['from']}, about {$q}% is fat-free mass. ".
                        ($q >= 60 ? 'Excellent lean gain.' : ($q >= 40 ? 'Normal for a lean bulk.' : 'More fat than ideal – consider trimming 150 kcal.')).
                        ' (Creatine adds about 1 kg of water in muscle, which shows up as lean mass.)',
                    'status' => $q >= 40 ? 'good' : 'warn'];
            }
            if ($vsPrev['fat_share'] !== null) {
                $q = $vsPrev['fat_share'];
                $insights[] = ['label' => 'Quality of loss', 'value' => $q.'% fat',
                    'text' => 'Of the '.Format::kg(abs($vsPrev['weight']))." kg lost since {$vsPrev['from']}, about {$q}% is fat. ".
                        ($q >= 75 ? 'Excellent – muscle is being kept.' : ($q >= 50 ? 'Reasonable, but protect muscle: protein at every meal and keep training heavy enough.' : 'Too much lean mass lost: slow the deficit, raise protein and keep lifting with progression.')).
                        ' (Water and glycogen move fast early in a cut, so the first weeks overstate lean loss.)',
                    'status' => $q >= 50 ? 'good' : 'warn'];
            }
            $flags = array_merge($flags, $this->rateFlags($athlete, $vsPrev));
        }

        $targets = [];
        foreach ($athlete->bodyTargets() as $k => $t) {
            if (! array_key_exists($k, BodyScan::FIELDS) || ($t['min'] === null && $t['max'] === null)) {
                continue;
            }
            $v = $scan->{$k};
            if ($v === null) {
                continue;
            }
            $lo = $t['min'] ?? -INF;
            $hi = $t['max'] ?? INF;
            $targets[] = ['key' => $k, 'label' => BodyScan::FIELDS[$k][0], 'value' => $v, 'min' => $t['min'], 'max' => $t['max'],
                'status' => $v >= $lo && $v <= $hi ? 'hit' : ($v < $lo ? 'below' : 'above')];
        }

        return ['previous' => $vsPrev, 'baseline' => $vsBase, 'insights' => $insights, 'flags' => $flags, 'targets' => $targets];
    }

    /** FFMI bands: women carry less fat-free mass, so their bands sit about 4 points lower. */
    private function ffmiText(float $ffmi, bool $female): string
    {
        $shift = $female ? 4 : 0;

        return match (true) {
            $ffmi >= 22 - $shift => 'Very muscular.',
            $ffmi >= 20 - $shift => 'Above average – already well developed.',
            $ffmi >= 18 - $shift => 'Average.',
            default => 'Below average – lots of room to grow.',
        };
    }

    /**
     * Weekly rate against the athlete's plan.
     *
     * @return list<string>
     */
    private function rateFlags(User $athlete, array $vsPrev): array
    {
        $rate = $vsPrev['weekly_rate'];
        $plan = $athlete->weeklyRate();
        $planned = Format::signed($plan, 1).' kg/week';

        return match ($athlete->goalEnum()->direction()) {
            1 => match (true) {
                $rate > $plan + 0.2 => ["Gaining {$rate} kg/week – above the {$planned} target. Take away 150 kcal."],
                $rate < $plan - 0.15 && $vsPrev['days'] >= 21 => ["Gaining only {$rate} kg/week. Add 150 kcal (35 g carbs)."],
                default => [],
            },
            -1 => match (true) {
                $rate < $plan - 0.3 => ['Losing '.Format::kg(abs($rate))." kg/week – faster than the {$planned} plan, which risks muscle. Add 150 kcal."],
                $rate > $plan + 0.2 && $vsPrev['days'] >= 21 => ['Losing only '.Format::kg(max(0, -$rate))." kg/week against a {$planned} plan. Take away 150 kcal or add daily steps."],
                default => [],
            },
            default => abs($rate) > 0.3 && $vsPrev['days'] >= 21 ? ['Weight moving '.Format::signed($rate, 2).' kg/week while the plan is to hold it. Adjust calories by 150 kcal.'] : [],
        };
    }
}
