<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class BuildDashboardFilterOptions
{
    /**
     * @param ?array<int, int> $visibleUserIds
     * @param ?array<int, int> $selectedProjectIds
     * @return ?array<int, int>
     */
    public function personVisibleIds(?array $visibleUserIds, ?array $selectedProjectIds): ?array
    {
        if (is_null($selectedProjectIds) || $selectedProjectIds === []) {
            return $visibleUserIds;
        }

        $projectMemberIds = DB::table('project_user')->where('organization_id', tenant()?->getTenantKey())->whereIn('project_id', $selectedProjectIds)->pluck('user_id')->all();

        if (is_null($visibleUserIds)) {
            return $projectMemberIds;
        }

        return array_values(array_intersect($visibleUserIds, $projectMemberIds));
    }

    /**
     * @param ?array<int, int> $visibleUserIds
     * @param ?array<int, string> $selectedRoleSlugs
     * @return ?array<int, int>
     */
    public function roleVisibleIds(Organization $organization, ?array $visibleUserIds, ?array $selectedRoleSlugs): ?array
    {
        if (is_null($selectedRoleSlugs) || $selectedRoleSlugs === []) {
            return $visibleUserIds;
        }

        $roleMemberIds = $organization->users()->wherePivotIn('role_id', $organization->roles()->whereIn('slug', $selectedRoleSlugs)->pluck('id'))->pluck('users.id')->all();

        if (is_null($visibleUserIds)) {
            return $roleMemberIds;
        }

        return array_values(array_intersect($visibleUserIds, $roleMemberIds));
    }

    /**
     * @param ?array<int, int> $visibleProjectIds
     * @param ?array<int, int> $personVisibleIds
     * @return array{
     *     projectOptions: array<int, array{value: string, label: string}>,
     *     roleOptions: array<int, array{value: string, label: string}>,
     *     personOptions: array{active: array<int, array{value: string, label: string, avatar: ?string}>, deactivated: array<int, array{value: string, label: string, avatar: ?string}>},
     * }
     */
    public function handle(Organization $organization, ?array $visibleProjectIds, ?array $personVisibleIds): array
    {
        return [
            'projectOptions' => $this->projectOptions($visibleProjectIds),
            'roleOptions'    => $this->roleOptions(),
            'personOptions'  => $this->personOptions($organization, $personVisibleIds),
        ];
    }

    /**
     * @param ?array<int, int> $visibleProjectIds
     * @return array<int, array{value: string, label: string}>
     */
    private function projectOptions(?array $visibleProjectIds): array
    {
        return Project::query()
            ->visibleTo($visibleProjectIds)
            ->orderBy('name')
            ->get()
            ->map(fn(Project $project) => [
                'value' => (string) $project->id,
                'label' => $project->name,
            ])
            ->all();
    }

    /** @return array<int, array{value: string, label: string}> */
    private function roleOptions(): array
    {
        return Role::query()
            ->orderBy('name')
            ->get()
            ->map(fn(Role $role) => [
                'value' => $role->slug,
                'label' => $role->name,
            ])
            ->all();
    }

    /**
     * @param ?array<int, int> $visibleUserIds
     * @return array{active: array<int, array{value: string, label: string, avatar: ?string}>, deactivated: array<int, array{value: string, label: string, avatar: ?string}>}
     */
    private function personOptions(Organization $organization, ?array $visibleUserIds): array
    {
        $toOptions = fn(Collection $users) => $users
            ->map(fn(User $user) => [
                'value'  => (string) $user->id,
                'label'  => $user->name,
                'avatar' => $user->avatar,
            ])
            ->all();

        $scoped = fn(BelongsToMany $members): BelongsToMany => $members
            ->when(!is_null($visibleUserIds), fn(Builder $query) => $query->whereIn('users.id', $visibleUserIds));

        return [
            'active'      => $toOptions($scoped($organization->activeUsers())->orderBy('name')->get()),
            'deactivated' => $toOptions($scoped($organization->users()->wherePivotNotNull('deactivated_at'))->orderBy('name')->get()),
        ];
    }
}
