<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardVisibilityDTO;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

class ResolveDashboardVisibility
{
    public function handle(Organization $organization, User $actor): DashboardVisibilityDTO
    {
        $role = OrganizationUser::query()->forMember($organization, $actor)->value('role');

        if (in_array($role, [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN], true)) {
            return DashboardVisibilityDTO::full();
        }

        $projectIds = $actor->visibleProjectsIn($organization);

        if ($role === DefaultOrganizationRoles::MANAGER) {
            $userIds = DB::table('project_user')
                ->whereIn('project_id', $projectIds)
                ->pluck('user_id')
                ->push($actor->id)
                ->unique()
                ->values()
                ->all();

            return DashboardVisibilityDTO::manager($projectIds, $userIds);
        }

        return DashboardVisibilityDTO::member($projectIds, [$actor->id]);
    }
}
