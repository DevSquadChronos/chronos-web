<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\Project;
use App\Models\Role;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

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
            ->whereIn('slug', $requestedRoleSlugs)
            ->pluck('slug')
            ->all();

        return $roles === [] ? null : $roles;
    }

    /** @param ?array<int, int> $visibleUserIds */
    public function person(?int $requestedPersonId, ?array $visibleUserIds, Organization $organization): ?int
    {
        if (is_null($requestedPersonId)) {
            return null;
        }

        $exists = $organization->users()
            ->wherePivot('user_id', $requestedPersonId)
            ->when(!is_null($visibleUserIds), fn(Builder $query) => $query->whereIn('users.id', $visibleUserIds))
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
        $offered = fn(BelongsToMany $members): BelongsToMany => $members
            ->when(!is_null($offeredIds), fn(Builder $query) => $query->whereIn('users.id', $offeredIds))
            ->orderBy('name');

        if ($requestedIds !== []) {
            $requested = $offered($organization->users())->whereIn('users.id', $requestedIds)->pluck('users.id')->map(fn(mixed $id): int => (int) $id)->all();

            if ($requested !== []) {
                return $requested;
            }
        }

        return $offered($organization->activeUsers())->pluck('users.id')->map(fn(mixed $id): int => (int) $id)->all();
    }
}
