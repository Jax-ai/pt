<?php

namespace Database\Factories;

use App\Models\StravaAccount;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StravaAccount>
 */
class StravaAccountFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'athlete_id' => fake()->unique()->numberBetween(1_000_000, 99_999_999),
            'firstname' => fake()->firstName(),
            'lastname' => fake()->lastName(),
            'username' => fake()->userName(),
            'profile_url' => null,
            'access_token' => Str::random(40),
            'refresh_token' => Str::random(40),
            'expires_at' => now()->addHours(6),
            'scopes' => ['read', 'activity:read_all', 'activity:write'],
            'auto_post' => false,
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }
}
