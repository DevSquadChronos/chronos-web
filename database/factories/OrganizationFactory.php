<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Organization;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Organization> */
class OrganizationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name'     => fake()->company(),
            'timezone' => 'UTC',
        ];
    }

    public function inTimezone(string $timezone): static
    {
        return $this->state(['timezone' => $timezone]);
    }

    public function withoutPtoRequests(): static
    {
        return $this->state(fn() => ['pto_requests_enabled' => false]);
    }

    public function withTimeOffAllowance(float $hours): static
    {
        return $this->state(fn() => ['time_off_allowance_hours' => $hours]);
    }

    public function requiringTwoFactor(?CarbonInterface $since = null): static
    {
        return $this->afterCreating(function (Organization $organization) use ($since): void {
            $organization->two_factor_required_at = $since ?? now();
            $organization->save();
        });
    }
}
