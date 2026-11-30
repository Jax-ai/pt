<?php

namespace Database\Seeders;

use App\Models\Exercise;
use App\Models\NutritionTarget;
use App\Models\Phase;
use App\Models\PlannedWorkout;
use App\Models\WorkoutTemplate;
use App\Services\ProgramService;
use Illuminate\Database\Seeder;

class ProgramSeeder extends Seeder
{
    public function run(): void
    {
        $program = app(ProgramService::class);

        foreach (config('pt.phases') as $p) {
            Phase::updateOrCreate(['key' => $p['key']], [
                'name' => $p['name'], 'start_day' => $p['start_day'], 'end_day' => $p['end_day'],
                'start_date' => $program->dateForDay($p['start_day']), 'end_date' => $program->dateForDay($p['end_day']),
                'rir' => $p['rir'], 'set_mode' => $p['set_mode'], 'is_deload' => $p['deload'] ?? false, 'focus' => $p['focus'], 'notes' => $p['notes'],
                'calories' => $p['calories'], 'protein_min' => $p['protein'][0], 'protein_max' => $p['protein'][1], 'carbs' => $p['carbs'],
                'fat_min' => $p['fat'][0], 'fat_max' => $p['fat'][1],
            ]);
        }

        if (WorkoutTemplate::count() === 0) {
            foreach (config('pt.split') as $cycle => $t) {
                $tpl = WorkoutTemplate::create(['cycle_day' => $cycle, 'weekday' => $t['weekday'], 'name' => $t['name'], 'type' => $t['type'], 'focus' => $t['focus'], 'duration' => $t['duration']]);
                foreach ($t['exercises'] as $i => $e) {
                    $ex = Exercise::where('slug', $e['slug'])->firstOrFail();
                    $reps = isset($e['reps']) ? array_map('intval', explode('-', $e['reps'])) : [null, null];
                    $mins = isset($e['minutes']) ? array_map('intval', explode('-', $e['minutes'])) : [null, null];
                    $tpl->exercises()->create([
                        'exercise_id' => $ex->id, 'position' => $i + 1, 'sets' => $e['sets'], 'rep_min' => $reps[0], 'rep_max' => $reps[1] ?? $reps[0],
                        'seconds' => isset($e['seconds']) ? (int) explode('-', $e['seconds'])[0] : null,
                        'minutes_min' => $mins[0], 'minutes_max' => $mins[1] ?? $mins[0], 'superset' => $e['superset'] ?? null,
                        'extra_set_in_intensification' => $e['extra'] ?? false, 'note' => $e['note'] ?? null,
                    ]);
                }
            }
        }

        if (NutritionTarget::count() === 0) {
            foreach (Phase::orderBy('start_day')->get() as $phase) {
                $last = NutritionTarget::orderByDesc('effective_from')->first();
                if ($last && $last->calories === $phase->calories && $last->carbs === $phase->carbs) {
                    continue;
                }
                NutritionTarget::create([
                    'effective_from' => $phase->start_date, 'calories' => $phase->calories, 'protein_min' => $phase->protein_min, 'protein_max' => $phase->protein_max,
                    'carbs' => $phase->carbs, 'fat_min' => $phase->fat_min, 'fat_max' => $phase->fat_max, 'reason' => 'Program: '.$phase->name, 'source' => 'program',
                ]);
            }
        }

        if (PlannedWorkout::count() === 0) {
            $program->generate(1);
        }
    }
}
