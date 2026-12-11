<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<TrackingSessionPeriod> */
class TrackingSessionPeriodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tracking_session_id' => TrackingSession::factory(),
            'started_at'          => now()->subHour(),
            'ended_at'            => now()->subMinutes(30),
        ];
    }

    public function open(): static
    {
        return $this->state(fn() => ['ended_at' => null]);
    }
}
