<?php

declare(strict_types = 1);

namespace App\Actions\Organizations;

use App\Models\Organization;

class UpdateOrganizationTwoFactorRequirement
{
    public function handle(Organization $organization, bool $required): void
    {
        if ($required === $organization->requiresTwoFactor()) {
            return;
        }

        $organization->two_factor_required_at = $required ? now() : null;
        $organization->save();
    }
}
