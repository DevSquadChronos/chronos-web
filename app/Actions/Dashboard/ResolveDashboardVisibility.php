<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\DashboardVisibilityDTO;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

class ResolveDashboardVisibility
{
    public function handle(Organization $organization, User $actor): DashboardVisibilityDTO
    {
        $role = OrganizationUser::roleSlugOf($organization, $actor);

        if (in_array($role, [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN], true)) {
            return DashboardVisibilityDTO::full();
        }

        $projectIds = $actor->visibleProjectsIn($organization);

        if ($role === DefaultOrganizationRoles::MANAGER) {
            $userIds = DB::table('project_user')
                ->where('organization_id', $organization->id)
                ->whereIn('project_id', $projectIds)
                ->pluck('user_id')
                ->push($actor->id)
                ->unique()
                ->values()
                ->all();

            return DashboardVisibilityDTO::manager($projectIds, $userIds);
        }

        return DashboardVisibilityDTO::member(
            $this->projectsVisibleToMember($actor, $projectIds),
            [$actor->id],
        );
    }

    /**
     * @param array<int, int> $memberProjectIds
     *
     * @return array<int, int>
     */
    private function projectsVisibleToMember(User $actor, array $memberProjectIds): array
    {
        /** @var array<int, int> $trackedProjectIds */
        $trackedProjectIds = TimeEntry::query()
            ->where('user_id', $actor->id)
            ->distinct()
            ->pluck('project_id')
            ->all();

        /** @var array<int, int> $visible */
        $visible = collect($memberProjectIds)->merge($trackedProjectIds)->unique()->values()->all();

        return $visible;
    }
}
