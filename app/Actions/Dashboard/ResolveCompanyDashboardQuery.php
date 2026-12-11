<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Enums\DashboardScope;
use App\Features\ProductManagerReportingLine;
use App\Http\Requests\Dashboard\CompanyDashboardRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Laravel\Pennant\Feature;

class ResolveCompanyDashboardQuery
{
    public function __construct(private readonly ResolveDashboardVisibility $resolveDashboardVisibility) {}

    public function handle(Organization $organization, CompanyDashboardRequest $request): CompanyDashboardQueryDTO
    {
        $window   = $request->window();
        $previous = $window->previous();
        $roleSlug = $request->roleSlug();

        /** @var User $viewer */
        $viewer = $request->user();

        $projectIds = $scopeUserIds = null;

        if ($this->resolveDashboardVisibility->scopeFor($organization, $viewer) === DashboardScope::Organization) {
            $userIds = is_null($roleSlug)
                ? $this->membersAndTrackers($organization, $previous->from, $window->to)
                : $this->memberIds($organization, $roleSlug);
        } else {
            $reporting    = $this->reportingManagers($organization, $viewer);
            $projectIds   = $this->projectsOf($organization, [$viewer->id, ...$reporting]);
            $scopeUserIds = $this->managedPeople($organization, $viewer, $reporting, $projectIds, $previous->from, $window->to);
            $userIds      = is_null($roleSlug) ? $scopeUserIds : array_values(array_intersect($scopeUserIds, $this->memberIds($organization, $roleSlug)));
        }

        return new CompanyDashboardQueryDTO(
            organization: $organization,
            window: $window,
            previous: $previous,
            roleSlug: $roleSlug,
            userIds: $userIds,
            viewer: $viewer,
            projectIds: $projectIds,
            scopeUserIds: $scopeUserIds,
        );
    }

    /**
     * Product Managers who report directly to the viewer, when the reporting line is on for the workspace.
     *
     * @return list<int>
     */
    private function reportingManagers(Organization $organization, User $viewer): array
    {
        if (!Feature::for($organization)->active(ProductManagerReportingLine::class)) {
            return [];
        }

        return $this->sorted(OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('reports_to_user_id', $viewer->id)
            ->pluck('user_id')
            ->all());
    }

    /**
     * @param list<int> $userIds
     *
     * @return list<int>
     */
    private function projectsOf(Organization $organization, array $userIds): array
    {
        return $this->sorted(DB::table('project_user')
            ->where('organization_id', $organization->id)
            ->whereIn('user_id', $userIds)
            ->pluck('project_id')
            ->all());
    }

    /**
     * @param list<int> $reporting
     * @param list<int> $projectIds
     *
     * @return list<int>
     */
    private function managedPeople(Organization $organization, User $viewer, array $reporting, array $projectIds, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $projectMembers = DB::table('project_user')
            ->where('organization_id', $organization->id)
            ->whereIn('project_id', $projectIds)
            ->pluck('user_id')
            ->all();

        $excluded = OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->whereIn('roles.slug', [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::MANAGER])
            ->pluck('organization_user.user_id')
            ->map(fn(mixed $id) => (int) $id)
            ->diff($reporting)
            ->push($viewer->id)
            ->all();

        return $this->sorted(array_diff(
            [...$projectMembers, ...$this->trackerIds($organization, $from, $to, $projectIds), ...$reporting],
            $excluded,
        ));
    }

    /**
     * Members and people who tracked time in the window, former members included, in one query.
     *
     * @return list<int>
     */
    private function membersAndTrackers(Organization $organization, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $format = new TimeEntry()->getDateFormat();

        $trackers = TimeEntry::query()
            ->where('organization_id', $organization->id)
            ->where('started_at', '>=', $from->format($format))
            ->where('started_at', '<', $to->format($format))
            ->select('user_id')
            ->toBase();

        $userIds = OrganizationUser::query()
            ->inOrganization($organization)
            ->select('organization_user.user_id')
            ->toBase()
            ->union($trackers)
            ->pluck('user_id')
            ->all();

        return $this->sorted($userIds);
    }

    /** @return list<int> */
    private function memberIds(Organization $organization, ?string $roleSlug): array
    {
        /** @var list<int> $userIds */
        $userIds = OrganizationUser::query()
            ->inOrganization($organization)
            ->when(!is_null($roleSlug), fn(Builder $query) => $query
                ->withRoleSlug($roleSlug)
                ->where('roles.organization_id', $organization->id))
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
