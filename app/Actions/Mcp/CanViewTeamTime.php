<?php

declare(strict_types = 1);

namespace App\Actions\Mcp;

use App\Models\Organization;
use App\Models\User;

/**
 * MCP mirrors the dashboards: other people's time is only reachable for someone
 * whose role can open the admin or team dashboard. Everyone else sees their own
 * time, like the user dashboard.
 */
class CanViewTeamTime
{
    public function handle(Organization $organization, User $user): bool
    {
        return $user->can('viewAdminDashboard', $organization) || $user->can('viewTeamDashboard', $organization);
    }
}
