<?php

declare(strict_types = 1);

namespace Tests\Support;

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

/**
 * Helpers shared only by the cross-cutting organization default timezone tests.
 */
final class TimezoneConsistency
{
    /**
     * Two viewers of the same organization with no stored personal timezone, so both fall back
     * to the organization timezone.
     *
     * @return array<int, User>
     */
    public static function viewersWithoutPersonalZone(User $owner, Organization $organization): array
    {
        $owner->update(['timezone' => null]);

        $admin = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
        $admin->update(['timezone' => null, 'current_organization_id' => $organization->id]);

        return [$owner->refresh(), $admin->refresh()];
    }

    /** Parses the `H:MM:SS` duration the dashboard export writes into seconds. */
    public static function seconds(string $duration): int
    {
        [$hours, $minutes, $seconds] = array_map(intval(...), explode(':', $duration));

        return $hours * 3600 + $minutes * 60 + $seconds;
    }
}
