<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Support\Facades\Hash;

class AdminLoginCommandTest extends PtTestCase
{
    public function test_it_updates_email_and_password(): void
    {
        $this->artisan('pt:admin', ['--email' => 'me@example.com', '--password' => 'new-secret-pw', '--no-interaction' => true])
            ->assertSuccessful();

        $user = $this->user->fresh();
        $this->assertSame('me@example.com', $user->email);
        $this->assertTrue(Hash::check('new-secret-pw', $user->password));
        $this->assertSame(1, User::count());
    }

    public function test_it_prompts_for_details_interactively(): void
    {
        $this->artisan('pt:admin')
            ->expectsQuestion('Login email', 'coach@example.com')
            ->expectsQuestion('New password (leave blank to keep the current one)', 'another-pw-123')
            ->expectsQuestion('Confirm password', 'another-pw-123')
            ->assertSuccessful();

        $this->assertTrue(Hash::check('another-pw-123', $this->user->fresh()->password));
    }

    public function test_it_rejects_mismatched_confirmation(): void
    {
        $old = $this->user->password;
        $this->artisan('pt:admin')
            ->expectsQuestion('Login email', $this->user->email)
            ->expectsQuestion('New password (leave blank to keep the current one)', 'another-pw-123')
            ->expectsQuestion('Confirm password', 'typo')
            ->assertFailed();

        $this->assertSame($old, $this->user->fresh()->password);
    }

    public function test_it_rejects_short_passwords_and_bad_emails(): void
    {
        $this->artisan('pt:admin', ['--password' => 'short', '--no-interaction' => true])->assertFailed();
        $this->artisan('pt:admin', ['--email' => 'not-an-email', '--no-interaction' => true])->assertFailed();
    }

    public function test_it_creates_the_login_when_none_exists(): void
    {
        User::query()->delete();

        $this->artisan('pt:admin', ['--email' => 'new@example.com', '--generate' => true, '--no-interaction' => true])
            ->expectsOutputToContain('Password:')
            ->assertSuccessful();

        $this->assertSame('new@example.com', User::sole()->email);
    }

    public function test_new_login_works_on_the_sign_in_page(): void
    {
        $this->artisan('pt:admin', ['--email' => 'me@example.com', '--password' => 'new-secret-pw', '--no-interaction' => true]);

        $this->assertTrue(auth()->attempt(['email' => 'me@example.com', 'password' => 'new-secret-pw']));
    }
}
