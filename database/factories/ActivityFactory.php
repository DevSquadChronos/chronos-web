<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Activity;
use App\Models\TrackingSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Activity> */
class ActivityFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id'           => fn(array $attributes) => $this->organizationIdFrom(TrackingSession::class, $attributes['tracking_session_id'] ?? null),
            'tracking_session_id'       => fn(array $attributes) => TrackingSession::factory()->state(['organization_id' => $attributes['organization_id']]),
            'mouse_activity_percent'    => fake()->numberBetween(0, 100),
            'keyboard_activity_percent' => fake()->numberBetween(0, 100),
            'captured_at'               => now(),
        ];
    }
}
