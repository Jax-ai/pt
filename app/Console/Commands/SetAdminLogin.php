<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Sets (or creates) the first login – the owner account that the static MCP token acts as: email, name and password. */
class SetAdminLogin extends Command
{
    protected $signature = 'pt:admin
        {--email= : New login email}
        {--password= : New password (prompted for if left out)}
        {--name= : Display name}
        {--generate : Generate a random password and print it}';

    protected $description = 'Set the admin login email and password';

    public function handle(): int
    {
        $user = User::orderBy('id')->first();
        $creating = $user === null;

        $email = $this->option('email')
            ?? ($this->input->isInteractive() ? $this->ask('Login email', $user?->email ?? config('pt.admin.email')) : null)
            ?? $user?->email ?? config('pt.admin.email');

        $password = $this->resolvePassword($creating);
        if ($password === false) {
            return self::FAILURE;
        }

        $validator = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => 'required|email', 'password' => 'nullable|string|min:8'],
        );
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        if (User::where('email', $email)->when($user, fn ($q) => $q->whereKeyNot($user->id))->exists()) {
            $this->error("Another user already uses {$email}.");

            return self::FAILURE;
        }

        $user ??= new User;
        $user->email = $email;
        $user->name = $this->option('name') ?? $user->name ?? config('pt.admin.name');
        if ($password !== null) {
            $user->password = $password; // hashed by the model cast
            $user->setRememberToken(null);
        }
        $user->save();

        if ($password !== null && ! $creating) {
            $this->signOutEverywhere($user);
        }

        $this->info(($creating ? 'Created' : 'Updated')." login: {$user->email}");
        if ($this->option('generate')) {
            $this->warn("Password: {$password}");
        } elseif ($password === null) {
            $this->line('Password unchanged.');
        }

        return self::SUCCESS;
    }

    /** Returns the new password, null to keep the current one, or false on a mismatch. */
    private function resolvePassword(bool $creating): string|null|false
    {
        if ($this->option('generate')) {
            return Str::password(16, symbols: false);
        }
        if (($password = $this->option('password')) !== null) {
            return $password;
        }
        if (! $this->input->isInteractive()) {
            return $creating ? $this->fail('A password is needed to create the login: pass --password or --generate.') : null;
        }

        $password = $this->secret($creating ? 'Password' : 'New password (leave blank to keep the current one)') ?? '';
        if ($password === '') {
            return $creating ? $this->fail('A password is needed to create the login.') : null;
        }
        if ($this->secret('Confirm password') !== $password) {
            $this->error('Passwords do not match.');

            return false;
        }

        return $password;
    }

    /** Ends existing sessions so the old password stops working immediately. */
    private function signOutEverywhere(User $user): void
    {
        if (config('session.driver') === 'database') {
            DB::connection(config('session.connection'))
                ->table(config('session.table', 'sessions'))
                ->where('user_id', $user->id)
                ->delete();
        }
    }
}
