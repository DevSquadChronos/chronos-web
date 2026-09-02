<?php

declare(strict_types = 1);

namespace App\Http\Requests\Concerns;

use App\Models\Organization;

trait ChecksActiveMembership
{
    protected function isActiveOrganizationMember(int $userId): bool
    {
        /** @var Organization|null $organization */
        $organization = tenant();

        if ($organization === null) {
            return false;
        }

        return $organization->users()
            ->wherePivotNull('deactivated_at')
            ->whereKey($userId)
            ->exists();
    }
}
