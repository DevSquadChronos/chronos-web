<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

class ResolveCompanyDashboardQuery
{
    public function handle(Organization $organization, CompanyDashboardRequest $request): CompanyDashboardQueryDTO
    {
        $window   = $request->window();
        $roleSlug = $request->roleSlug();

        /** @var User $viewer */
        $viewer = $request->user();

        if ($viewer->isOwnerOf($organization)) {
            $userIds = $roleSlug === null
                ? $this->sorted([...$this->memberIds($organization, null), ...$this->trackerIds($organization, $window->previous()->from, $window->to, null)])
                : $this->memberIds($organization, $roleSlug);

            return new CompanyDashboardQueryDTO(
                organization: $organization,
                window: $window,
                previous: $window->previous(),
                roleSlug: $roleSlug,
                userIds: $userIds,
                viewer: $viewer,
            );
        }

        $projectIds   = $viewer->visibleProjectsIn($organization);
        $scopeUserIds = $this->managedPeople($organization, $viewer, $projectIds, $window->previous()->from, $window->to);

        return new CompanyDashboardQueryDTO(
            organization: $organization,
            window: $window,
            previous: $window->previous(),
            roleSlug: $roleSlug,
            userIds: $roleSlug === null ? $scopeUserIds : array_values(array_intersect($scopeUserIds, $this->memberIds($organization, $roleSlug))),
            viewer: $viewer,
            projectIds: $projectIds,
            scopeUserIds: $scopeUserIds,
        );
    }

    /**
     * @param array<int, int> $projectIds
     *
     * @return list<int>
     */
    private function managedPeople(Organization $organization, User $viewer, array $projectIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $projectMembers = DB::table('project_user')
            ->where('organization_id', $organization->id)
            ->whereIn('project_id', $projectIds)
            ->pluck('user_id')
            ->all();

        $activeMembers = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->whereNull('deactivated_at')
            ->pluck('user_id')
            ->all();

        $excluded = OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->whereIn('roles.slug', [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::MANAGER])
            ->pluck('organization_user.user_id')
            ->map(fn(mixed $id) => (int) $id)
            ->push($viewer->id)
            ->all();

        return $this->sorted(array_diff(
            [...$projectMembers, ...array_diff($this->trackerIds($organization, $from, $to, $projectIds), $activeMembers)],
            $excluded,
        ));
    }

    /** @return list<int> */
    private function memberIds(Organization $organization, ?string $roleSlug): array
    {
        /** @var list<int> $userIds */
        $userIds = OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->when($roleSlug !== null, fn($query) => $query
                ->join('roles', 'roles.id', '=', 'organization_user.role_id')
                ->where('roles.organization_id', $organization->id)
                ->where('roles.slug', $roleSlug))
            ->orderBy('organization_user.user_id')
            ->pluck('organization_user.user_id')
            ->map(fn(mixed $id) => (int) $id)
            ->all();

        return $userIds;
    }

    /**
     * People who tracked time in the window, including former members.
     *
     * @param ?array<int, int> $projectIds
     *
     * @return array<int, int>
     */
    private function trackerIds(Organization $organization, CarbonImmutable $from, CarbonImmutable $to, ?array $projectIds): array
    {
        $format = new TimeEntry()->getDateFormat();

        /** @var array<int, int> $trackerIds */
        $trackerIds = TimeEntry::query()
            ->where('organization_id', $organization->id)
            ->when($projectIds !== null, fn($query) => $query->whereIn('project_id', $projectIds ?? []))
            ->where('started_at', '>=', $from->format($format))
            ->where('started_at', '<', $to->format($format))
            ->distinct()
            ->pluck('user_id')
            ->all();

        return $trackerIds;
    }

    /**
     * @param array<int, int|string> $userIds
     *
     * @return list<int>
     */
    private function sorted(array $userIds): array
    {
        $unique = array_values(array_unique(array_map(intval(...), $userIds)));
        sort($unique);

        return $unique;
    }
}
