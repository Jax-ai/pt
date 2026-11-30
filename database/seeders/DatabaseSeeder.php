<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $email = config('pt.admin.email');
        $password = config('pt.admin.password') ?: Str::password(16, symbols: false);
        if (! User::where('email', $email)->exists()) {
            User::create(['name' => config('pt.admin.name'), 'email' => $email, 'password' => Hash::make($password)]);
            if (! config('pt.admin.password')) {
                $this->command?->warn("Created login {$email} with password: {$password}");
            }
        }

        $this->call([ExerciseSeeder::class, ProgramSeeder::class, BaselineSeeder::class]);
    }
}
