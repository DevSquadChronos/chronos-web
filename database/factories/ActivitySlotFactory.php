<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\ActivitySlot;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/** @extends Factory<ActivitySlot> */
class ActivitySlotFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        $samples = fake()->numberBetween(1, 5);
        $peak    = fake()->numberBetween(0, 100);

        return [
            'organization_id'     => fn() => $this->currentOrganizationId(),
            'user_id'             => User::factory(),
            'slot_start'          => Carbon::today()->addMinutes(5 * fake()->numberBetween(96, 216)),
            'project_id'          => 0,
            'covered'             => true,
            'covering_project_id' => 0,
            'in_timer_period'     => true,
            'samples'             => $samples,
            'activity_sum'        => $peak * $samples,
            'idle_units'          => (100 - $peak) * $samples,
            'zero_samples'        => $peak === 0 ? $samples : 0,
            'meeting_samples'     => 0,
        ];
    }
}
