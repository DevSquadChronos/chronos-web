<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\Device;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Device> */
class DeviceFactory extends Factory
{
    use InheritsOrganization;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'organization_id' => fn() => $this->currentOrganizationId(),
            'user_id'         => User::factory(),
            'identifier'      => fake()->uuid(),
            'computer_name'   => ucfirst(fake()->firstName()) . 's-MacBook-Pro.local',
            'app_version'     => fake()->semver(),
        ];
    }

    public function forMember(User $user): static
    {
        return $this->state(fn() => ['user_id' => $user->id]);
    }
}
