<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\CurrentAthlete;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    /** Fresh install: the exercise library, then the first account with the original athlete's profile and program. */
    public function run(): void
    {
        $this->call(ExerciseSeeder::class);

        $email = config('pt.admin.email');
        $password = config('pt.admin.password') ?: Str::password(16, symbols: false);
        $user = User::where('email', $email)->first();
        if (! $user) {
            $profile = collect(config('pt.default_athlete'))->except(['program_start', 'program_days'])->all();
            $user = User::create(['name' => config('pt.admin.name'), 'email' => $email, 'password' => Hash::make($password)] + $profile);
            if (! config('pt.admin.password')) {
                $this->command?->warn("Created login {$email} with password: {$password}");
            }
        }

        app(CurrentAthlete::class)->as($user, fn () => $this->call([ProgramSeeder::class, BaselineSeeder::class]));
    }
}
