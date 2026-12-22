<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<User> */
class UserFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return ['geckox_id' => fake()->unique()->numberBetween(1, 9_999_999), 'name' => fake()->name(), 'email' => fake()->unique()->safeEmail(), 'email_verified' => true, 'locale' => 'bn', 'digits' => 'bn', 'access_checked_at' => now(), 'ai_consent_at' => now()];
    }
}
