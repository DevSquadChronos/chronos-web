<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Enums\DashboardScope;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DashboardVisibility;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

class ResolveDashboardVisibility
{
    public function handle(Organization $organization, User $actor): DashboardVisibility
    {
        $role = OrganizationUser::query()->forMember($organization, $actor)->value('role');

        if (in_array($role, [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN], true)) {
            return new DashboardVisibility(
                scope: DashboardScope::Organization,
                projectIds: null,
                userIds: null,
                canFilterByPerson: true,
                canFilterByRole: true,
            );
        }

        $projectIds = DB::table('project_user')
            ->where('user_id', $actor->id)
            ->pluck('project_id')
            ->all();

        if ($role === DefaultOrganizationRoles::MANAGER) {
            $userIds = DB::table('project_user')
                ->whereIn('project_id', $projectIds)
                ->pluck('user_id')
                ->push($actor->id)
                ->unique()
                ->values()
                ->all();

            return new DashboardVisibility(
                scope: DashboardScope::Projects,
                projectIds: $projectIds,
                userIds: $userIds,
                canFilterByPerson: true,
                canFilterByRole: false,
            );
        }

        return new DashboardVisibility(
            scope: DashboardScope::Self,
            projectIds: $this->projectsVisibleToMember($actor, $projectIds),
            userIds: [$actor->id],
            canFilterByPerson: false,
            canFilterByRole: false,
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
