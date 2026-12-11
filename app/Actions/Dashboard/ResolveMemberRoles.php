<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\OrganizationUser;

class ResolveMemberRoles
{
    /**
     * @param list<int> $userIds
     *
     * @return array<int, array{slug: string, name: string, active: bool, expectedWeeklyHours: float}>
     */
    public function handle(Organization $organization, array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $defaultWeeklyHours = $organization->expectedWeeklyHours();

        return OrganizationUser::query()
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->where('organization_user.organization_id', $organization->id)
            ->where('roles.organization_id', $organization->id)
            ->whereIn('organization_user.user_id', $userIds)
            ->toBase()
            ->get([
                'organization_user.user_id',
                'organization_user.deactivated_at',
                'organization_user.expected_weekly_hours',
                'roles.slug',
                'roles.name',
            ])
            ->mapWithKeys(fn(object $row) => [(int) $row->user_id => [
                'slug'                => (string) $row->slug,
                'name'                => (string) $row->name,
                'active'              => $row->deactivated_at === null,
                'expectedWeeklyHours' => $row->expected_weekly_hours !== null
                    ? (float) $row->expected_weekly_hours
                    : $defaultWeeklyHours,
            ]])
            ->all();
    }
}
