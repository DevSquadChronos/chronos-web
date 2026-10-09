<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;

class ResolveDashboardFilters
{
    /**
     * @param array<int, int> $requestedProjectIds
     * @param ?array<int, int> $visibleProjectIds
     * @return ?array<int, int>
     */
    public function projects(array $requestedProjectIds, ?array $visibleProjectIds): ?array
    {
        if ($requestedProjectIds === []) {
            return null;
        }

        $projects = Project::query()
            ->whereIn('id', $requestedProjectIds)
            ->visibleTo($visibleProjectIds)
            ->pluck('id')
            ->all();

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

        $roles = Role::query()
            ->assignable()
            ->whereIn('slug', $requestedRoleSlugs)
            ->pluck('slug')
            ->all();

        return $roles === [] ? null : $roles;
    }

    /** @param ?array<int, int> $visibleUserIds */
    public function person(?int $requestedPersonId, ?array $visibleUserIds, Organization $organization): ?int
    {
        if ($requestedPersonId === null) {
            return null;
        }

        $exists = $organization->users()
            ->wherePivot('user_id', $requestedPersonId)
            ->when($visibleUserIds !== null, fn($query) => $query->whereIn('users.id', $visibleUserIds))
            ->exists();

        return $exists ? $requestedPersonId : null;
    }

    /**
     * @param array<int, int> $requestedIds
     * @param ?array<int, int> $offeredIds
     * @return array<int, int>
     */
    public function people(array $requestedIds, ?array $offeredIds, Organization $organization): array
    {
        $offered = fn() => $organization->users()
            ->when($offeredIds !== null, fn($query) => $query->whereIn('users.id', $offeredIds))
            ->orderBy('name');

        if ($requestedIds !== []) {
            $requested = $offered()->whereIn('users.id', $requestedIds)->pluck('users.id')->map(fn($id) => (int) $id)->all();

            if ($requested !== []) {
                return $requested;
            }
        }

        return $offered()->wherePivotNull('deactivated_at')->pluck('users.id')->map(fn($id) => (int) $id)->all();
    }
}
