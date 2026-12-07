<?php

declare(strict_types = 1);

namespace Database\Factories;

use App\Models\PlatformSetting;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<PlatformSetting> */
class PlatformSettingFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'allow_organization_creation' => true,
        ];
    }

    public function organizationCreationDisabled(): self
    {
        return $this->state(['allow_organization_creation' => false]);
    }
}
