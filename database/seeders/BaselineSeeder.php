<?php

namespace Database\Seeders;

use App\Models\BodyScan;
use App\Models\CoachNote;
use App\Models\DailyLog;
use Illuminate\Database\Seeder;

class BaselineSeeder extends Seeder
{
    public function run(): void
    {
        // Technogym scan, 14 Nov 2026 (screenshots supplied with the program).
        if (! BodyScan::whereDate('date', '2026-11-14')->exists()) {
            BodyScan::create([
                'date' => '2026-11-14', 'source' => 'technogym', 'score' => 88, 'weight' => 73.0, 'bmi' => 23.1,
                'body_fat_pct' => 13.3, 'fat_mass' => 9.7, 'smm' => 36.3, 'smm_pct' => 49.7, 'tbw' => 46.3, 'tbw_pct' => 63.5,
                'ffm' => 63.3, 'ffm_pct' => 86.7, 'slm' => 59.8, 'slm_pct' => 81.9, 'ecw' => 17.1, 'ecw_pct' => 36.9,
                'icw' => 29.2, 'icw_pct' => 63.07, 'phase_angle' => 7, 'bmc' => 3.6, 'bmc_pct' => 4.93, 'bmr' => 1751,
                'notes' => 'Baseline scan before the 100-day program.',
            ]);
        }
        DailyLog::firstOrCreate(['date' => '2026-11-14'], ['weight' => 73.0, 'notes' => 'Scan day']);

        if (CoachNote::count() === 0) {
            CoachNote::create([
                'date' => '2026-11-29', 'author' => 'claude', 'type' => 'program_change', 'pinned' => true,
                'title' => '100-day lean bulk: block one',
                'body' => "Goal: maximum lean size by Day 100 (10 March 2027) – 73 → 77–78 kg at about +0.3 kg/week, body fat 13–15%, skeletal muscle 37.5–38.5 kg.\n\n".
                    "Train 7 days a week: 5 lifting days, 1 recovery day, 1 short pump day. Every muscle twice a week. Double progression on every lift.\n\n".
                    "The scale steers the plan: weigh daily, and every Monday compare weekly averages to adjust calories. Re-scan on Day 50 (19 Jan) and Day 100 (10 Mar) under the same conditions.\n\n".
                    "Knee rule: pain up to 3/10 is fine if gone by the next morning; anything more means swap the exercise for the week.",
            ]);
        }
    }
}
