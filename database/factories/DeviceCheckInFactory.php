<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Device;
use App\Models\DeviceCheckIn;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<DeviceCheckIn> */
class DeviceCheckInFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn(array $attributes) => $this->organizationIdFrom(Device::class, $attributes['device_id'] ?? null),
            'device_id'       => fn(array $attributes) => Device::factory()->state(['organization_id' => $attributes['organization_id']]),
            'seen_at'         => DeviceCheckIn::slotFor(now()),
        ];
    }

    public function at(CarbonImmutable $moment): static
    {
        return $this->state(fn() => ['seen_at' => DeviceCheckIn::slotFor($moment)]);
    }
}
