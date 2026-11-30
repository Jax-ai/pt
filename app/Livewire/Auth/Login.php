<?php

namespace App\Livewire\Auth;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Sign in')]
class Login extends Component
{
    public string $email = '';

    public string $password = '';

    public function login()
    {
        $this->validate(['email' => 'required|email', 'password' => 'required']);
        $key = 'login:'.request()->ip();
        if (RateLimiter::tooManyAttempts($key, 6)) {
            $this->addError('email', 'Too many attempts. Try again in '.RateLimiter::availableIn($key).' s.');

            return;
        }
        if (! Auth::attempt(['email' => $this->email, 'password' => $this->password], true)) {
            RateLimiter::hit($key, 120);
            $this->addError('email', 'Those details don\'t match.');

            return;
        }
        RateLimiter::clear($key);
        session()->regenerate();

        return $this->redirectIntended(route('dashboard'), navigate: false);
    }

    public function render()
    {
        return view('livewire.auth.login');
    }
}
