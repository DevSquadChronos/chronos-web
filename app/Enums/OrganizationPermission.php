<?php

declare(strict_types = 1);

namespace App\Enums;

enum OrganizationPermission: string
{
    case ManageOrganization  = 'manage organization';
    case ManageMembers       = 'manage members';
    case DeactivateMembers   = 'deactivate members';
    case ManageRoles         = 'manage roles';
    case ManageProjects      = 'manage projects';
    case ManageAlerts        = 'manage alerts';
    case ManageTeamTime      = 'manage team time';
    case ApproveTimeOff      = 'approve time off';
    case ViewTeamScreencasts = 'view team screencasts';
    case ViewAdminDashboard  = 'view admin dashboard';
    case ViewTeamDashboard   = 'view team dashboard';
    case ViewUserDashboard   = 'view user dashboard';
    case ViewSecurityEvents  = 'view security events';

    public function label(): string
    {
        return match ($this) {
            self::ManageOrganization  => 'Manage settings',
            self::ManageMembers       => 'Manage members',
            self::DeactivateMembers   => 'Deactivate members',
            self::ManageRoles         => 'Manage roles',
            self::ManageProjects      => 'Manage projects',
            self::ManageAlerts        => 'Manage alerts',
            self::ManageTeamTime      => 'Manage team time',
            self::ApproveTimeOff      => 'Approve time off',
            self::ViewTeamScreencasts => 'View team screencasts',
            self::ViewAdminDashboard  => 'View admin dashboard',
            self::ViewTeamDashboard   => 'View team dashboard',
            self::ViewUserDashboard   => 'View user dashboard',
            self::ViewSecurityEvents  => 'View security events',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::ManageOrganization  => 'Change organization settings',
            self::ManageMembers       => 'View and invite members',
            self::DeactivateMembers   => 'Deactivate and reactivate members',
            self::ManageRoles         => "Change a member's role",
            self::ManageProjects      => 'Create and manage projects',
            self::ManageAlerts        => 'Create and manage alerts',
            self::ManageTeamTime      => "View and correct other members' time",
            self::ApproveTimeOff      => 'Approve or decline paid time off requests',
            self::ViewTeamScreencasts => "View other members' screencasts",
            self::ViewAdminDashboard  => 'View organization-wide time and activity',
            self::ViewTeamDashboard   => "View and compare the team's time and activity",
            self::ViewUserDashboard   => 'View their own time and activity',
            self::ViewSecurityEvents  => 'Review suspicious activity on tracked computers',
        };
    }
}
