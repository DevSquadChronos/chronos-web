<?php

declare(strict_types = 1);

namespace App\Actions\Organizations;

use App\Models\PlatformSetting;

class UpdateOrganizationCreationAvailability
{
    public function handle(bool $allowed): void
    {
        $settings = PlatformSetting::current();

        if ($settings->allow_organization_creation === $allowed) {
            return;
        }

        $settings->allow_organization_creation = $allowed;
        $settings->save();
    }
}
