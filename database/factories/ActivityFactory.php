<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Activity;
use App\Models\TrackingSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Activity> */
class ActivityFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'tracking_session_id'       => TrackingSession::factory(),
            'mouse_activity_percent'    => fake()->numberBetween(0, 100),
            'keyboard_activity_percent' => fake()->numberBetween(0, 100),
            'captured_at'               => now(),
        ];
    }
}
