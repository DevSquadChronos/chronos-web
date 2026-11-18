<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\GoogleCalendarConnection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/** @extends Factory<GoogleCalendarConnection> */
class GoogleCalendarConnectionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id'          => User::factory(),
            'google_email'     => fake()->safeEmail(),
            'access_token'     => Str::random(40),
            'refresh_token'    => Str::random(40),
            'token_expires_at' => now()->addHour(),
        ];
    }

    public function expired(): static
    {
        return $this->state(['token_expires_at' => now()->subMinute()]);
    }
}
