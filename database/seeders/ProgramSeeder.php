<?php

namespace Database\Seeders;

use App\Services\ProgramService;
use Illuminate\Database\Seeder;

/** The original 100-day lean bulk (config/pt.php) for the current athlete. Run as that athlete (see DatabaseSeeder). */
class ProgramSeeder extends Seeder
{
    public function run(): void
    {
        $program = app(ProgramService::class);
        if ($program->hasProgram()) {
            return;
        }

        $program->define([
            'start' => config('pt.default_athlete.program_start'),
            'days' => config('pt.default_athlete.program_days'),
            'phases' => config('pt.phases'),
            'split' => collect(config('pt.split'))->map(fn (array $day, int $cycle) => ['cycle_day' => $cycle] + $day)->values()->all(),
            'strength_test' => config('pt.strength_test'),
        ]);
    }
}
