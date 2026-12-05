<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\Goal;
use App\Support\Sex;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** A female athlete. */
    public function female(): static
    {
        return $this->state(fn (array $attributes) => ['sex' => Sex::Female->value]);
    }

    /** An athlete with this goal (and its default weekly rate). */
    public function goal(Goal $goal): static
    {
        return $this->state(fn (array $attributes) => ['goal' => $goal->value]);
    }

    /**
     * An athlete with one limitation, e.g. a wrist with a load cap.
     *
     * @param  array<string, float>  $caps  exercise slug => max kg
     * @param  list<string>  $avoid  exercise slugs
     */
    public function limitation(string $joint, int $painLimit = 3, array $caps = [], array $avoid = []): static
    {
        return $this->state(fn (array $attributes) => ['limitations' => [
            ...($attributes['limitations'] ?? []),
            ['joint' => $joint, 'side' => null, 'pain_limit' => $painLimit, 'notes' => null, 'avoid' => $avoid, 'caps' => $caps],
        ]]);
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
