<?php

namespace Database\Factories;

use App\Models\User;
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

    /**
     * Participants need at least one goal before they can use lessons (see
     * EnsureParticipantHasGoal), so factory participants start with one.
     * Use withoutGoal() to test the "set your first goal" gate itself.
     */
    public function configure(): static
    {
        return $this->afterCreating(function (User $user) {
            // user_type falls back to the column default ("participant") when not given.
            if (($user->user_type ?? 'participant') === 'participant') {
                $user->goals()->create(['title' => 'Starter goal', 'source' => 'self', 'created_by' => $user->id]);
            }
        });
    }

    public function withoutGoal(): static
    {
        return $this->afterCreating(fn (User $user) => $user->goals()->delete());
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
