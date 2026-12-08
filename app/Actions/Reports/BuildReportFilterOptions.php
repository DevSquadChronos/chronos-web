<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Dashboard\BuildDashboardFilterOptions;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;

class BuildReportFilterOptions
{
    public function __construct(private readonly BuildDashboardFilterOptions $buildDashboardFilterOptions) {}

    /**
     * @return array{
     *     teamOptions: array<int, array{value: string, label: string, count: int}>,
     *     projectOptions: array<int, array{value: string, label: string}>,
     *     personOptions: array{active: array<int, array{value: string, label: string, avatar: ?string, role: ?string}>, deactivated: array<int, array{value: string, label: string, avatar: ?string, role: ?string}>},
     * }
     */
    public function handle(Organization $organization, ReportQueryDTO $query): array
    {
        $offeredPeopleIds = is_null($query->offeredPeopleIds)
            ? null
            : array_values(array_unique([...$query->offeredPeopleIds, ...$query->selectedPeopleIds]));

        $dashboardOptions = $this->buildDashboardFilterOptions->handle($organization, $query->visibleProjectIds, $offeredPeopleIds);

        return [
            'teamOptions'    => $this->teamOptions($organization, $query->visiblePeopleIds),
            'projectOptions' => $dashboardOptions['projectOptions'],
            'personOptions'  => $this->withRoles($organization, $dashboardOptions['personOptions']),
        ];
    }

    /**
     * @param array{active: array<int, array{value: string, label: string, avatar: ?string}>, deactivated: array<int, array{value: string, label: string, avatar: ?string}>} $personOptions
     * @return array{active: array<int, array{value: string, label: string, avatar: ?string, role: ?string}>, deactivated: array<int, array{value: string, label: string, avatar: ?string, role: ?string}>}
     */
    private function withRoles(Organization $organization, array $personOptions): array
    {
        $userIds = array_map(
            fn(array $option) => (int) $option['value'],
            [...$personOptions['active'], ...$personOptions['deactivated']],
        );

        $roles = OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->whereIn('organization_user.user_id', $userIds)
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->pluck('roles.name', 'organization_user.user_id');

        $withRole = fn(array $option) => [
            'value'  => $option['value'],
            'label'  => $option['label'],
            'avatar' => $option['avatar'],
            'role'   => $roles[(int) $option['value']] ?? null,
        ];

        return [
            'active'      => array_map($withRole, $personOptions['active']),
            'deactivated' => array_map($withRole, $personOptions['deactivated']),
        ];
    }

    /**
     * @param ?array<int, int> $visibleUserIds
     * @return array<int, array{value: string, label: string, count: int}>
     */
    private function teamOptions(Organization $organization, ?array $visibleUserIds): array
    {
        $counts = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->active()
            ->when(!is_null($visibleUserIds), fn(Builder $query) => $query->whereIn('user_id', $visibleUserIds ?? []))
            ->selectRaw('role_id, count(*) as total')
            ->groupBy('role_id')
            ->pluck('total', 'role_id');

        return Role::query()
            ->orderBy('name')
            ->get()
            ->map(fn(Role $role) => [
                'value' => $role->slug,
                'label' => $role->name,
                'count' => (int) data_get($counts, $role->id, 0),
            ])
            ->all();
    }
}
