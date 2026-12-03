<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\AdminDashboardQueryDTO;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class AdminDashboardMembers
{
    /**
     * Null means no member filter applies, so every member of the organization counts.
     *
     * @return ?array<int, int>
     */
    public function filteredIds(AdminDashboardQueryDTO $query): ?array
    {
        $ids = $query->visibleUserIds;

        if ($query->roleSlugs) {
            $roleMemberIds = $this->idsForRoles($query->roleSlugs);
            $ids           = is_null($ids) ? $roleMemberIds : array_intersect($ids, $roleMemberIds);
        }

        if ($query->projectIds) {
            $projectMemberIds = $this->idsForProjects($query->projectIds);
            $ids              = is_null($ids) ? $projectMemberIds : array_intersect($ids, $projectMemberIds);
        }

        return is_null($ids) ? null : array_values($ids);
    }

    /**
     * @param array<int, string> $roleSlugs
     * @return array<int, int>
     */
    public function idsForRoles(array $roleSlugs): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var array<int, int> */
        return $organization->users()->wherePivotIn('role_id', $organization->roles()->whereIn('slug', $roleSlugs)->pluck('id'))->pluck('users.id')->all();
    }

    /**
     * @param ?array<int, string> $roleSlugs
     * @return array<string, string>
     */
    public function roleNames(?array $roleSlugs): array
    {
        /** @var array<string, string> */
        return Role::query()
            ->when($roleSlugs, fn(Builder $query, array $slugs) => $query->whereIn('slug', $slugs))
            ->pluck('name', 'slug')
            ->all();
    }

    /** @return array<int, string> */
    public function roleSlugByUserId(): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var array<int, string> */
        return OrganizationUser::query()
            ->where('organization_user.organization_id', $organization->id)
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->pluck('roles.slug', 'organization_user.user_id')
            ->all();
    }

    /**
     * @param array<int, int> $projectIds
     * @return array<int, int>
     */
    private function idsForProjects(array $projectIds): array
    {
        /** @var array<int, int> */
        return DB::table('project_user')
            ->where('organization_id', tenant()?->getTenantKey())
            ->whereIn('project_id', $projectIds)
            ->distinct()
            ->pluck('user_id')
            ->all();
    }
}
