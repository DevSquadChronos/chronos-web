<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;

class ResolveDashboardFilters
{
    /**
     * @param array<int, int> $requestedProjectIds
     * @param ?array<int, int> $visibleProjectIds
     * @return ?array<int, int>
     */
    public function projects(array $requestedProjectIds, ?array $visibleProjectIds): ?array
    {
        $projects = collect($requestedProjectIds)
            ->filter(fn(int $project) => $visibleProjectIds === null || in_array($project, $visibleProjectIds, true))
            ->unique()
            ->values()
            ->all();

        if ($projects === []) {
            return null;
        }

        $existingIds = Project::query()->whereIn('id', $projects)->pluck('id')->all();

        $projects = array_values(array_intersect($projects, $existingIds));

        return $projects === [] ? null : $projects;
    }

    /**
     * @param array<int, string> $requestedRoleSlugs
     * @return ?array<int, string>
     */
    public function roles(array $requestedRoleSlugs, bool $canFilterByRole): ?array
    {
        if (!$canFilterByRole || $requestedRoleSlugs === []) {
            return null;
        }

        $validSlugs = Role::query()
            ->whereNot('slug', DefaultOrganizationRoles::CUSTOM)
            ->pluck('slug')
            ->all();

        $roles = collect($requestedRoleSlugs)
            ->filter(fn(string $role) => in_array($role, $validSlugs, true))
            ->unique()
            ->values()
            ->all();

        return $roles === [] ? null : $roles;
    }

    /** @param ?array<int, int> $visibleUserIds */
    public function person(?int $requestedPersonId, ?array $visibleUserIds, Organization $organization): ?int
    {
        if ($requestedPersonId === null) {
            return null;
        }

        if ($visibleUserIds !== null && !in_array($requestedPersonId, $visibleUserIds, true)) {
            return null;
        }

        return $organization->users()->wherePivot('user_id', $requestedPersonId)->exists() ? $requestedPersonId : null;
    }
}
