<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Support\Goal;
use App\Support\Sex;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Adds another athlete (or updates one, by email). Each athlete signs in with their own login, connects Claude to their
 * own account and only ever sees their own data. Their program is then built by Claude (set_program).
 */
class CreateAthlete extends Command
{
    protected $signature = 'pt:user
        {email : Login email}
        {--name= : Display name (required for a new athlete)}
        {--password= : Password}
        {--generate : Generate a random password and print it}
        {--sex= : male or female}
        {--goal= : lean_bulk, recomposition, fat_loss, weight_loss or maintenance}';

    protected $description = 'Create or update an athlete login (email, name, password, sex, goal)';

    public function handle(): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $user = User::where('email', $email)->first();
        $password = $this->option('generate') ? Str::password(16, symbols: false) : $this->option('password');

        $validator = Validator::make(
            ['email' => $email, 'name' => $this->option('name'), 'password' => $password, 'sex' => $this->option('sex'), 'goal' => $this->option('goal')],
            [
                'email' => ['required', 'email'],
                'name' => [$user ? 'nullable' : 'required', 'string', 'max:80'],
                'password' => [$user ? 'nullable' : 'required', 'string', 'min:10'],
                'sex' => ['nullable', Rule::in(array_keys(Sex::options()))],
                'goal' => ['nullable', Rule::in(array_keys(Goal::options()))],
            ],
            ['password.required' => 'A password is needed for a new athlete: pass --password or --generate.'],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $creating = $user === null;
        $user ??= new User(['email' => $email]);
        $user->fill(array_filter([
            'name' => $this->option('name'),
            'sex' => $this->option('sex'),
            'goal' => $this->option('goal'),
        ], fn ($value) => $value !== null));
        if ($password !== null) {
            $user->password = $password; // hashed by the model cast
            $user->setRememberToken(null);
        }
        $user->save();

        $this->info(($creating ? 'Created' : 'Updated')." athlete: {$user->name} <{$user->email}>");
        if ($this->option('generate')) {
            $this->warn("Password: {$password}");
        }
        if ($creating) {
            $this->line('Next: they sign in, fill in Settings → Profile and limitations, and connect Claude to '.url('/mcp').' with the same login.');
        }

        return self::SUCCESS;
    }
}
