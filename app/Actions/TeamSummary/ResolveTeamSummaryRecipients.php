<?php

declare(strict_types = 1);

namespace App\Actions\TeamSummary;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who gets an organization's weekly team summary and whose rows each of them sees:
 * owners and admins see every active member and all their hours, managers see the
 * active members of the projects they belong to and only the hours on those projects,
 * as in Reports. People who turned the summary off are left out.
 */
class ResolveTeamSummaryRecipients
{
    /**
     * @return list<array{user: User, role: string, memberIds: list<int>, projectIds: ?list<int>}> projectIds is null for owners and admins
     */
    public function handle(Organization $organization): array
    {
        /** @var array<int, string> $roles */
        $roles = OrganizationUser::query()
            ->inOrganization($organization)
            ->active()
            ->withRoleSlug([DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN, DefaultOrganizationRoles::MANAGER])
            ->leftJoin('member_preferences', 'member_preferences.user_id', '=', 'organization_user.user_id')
            ->whereRaw('COALESCE(member_preferences.weekly_team_summary_enabled, 1) = 1')
            ->pluck('roles.slug', 'organization_user.user_id')
            ->all();

        if ($roles === []) {
            return [];
        }

        $activeMemberIds = array_values(OrganizationUser::query()
            ->inOrganization($organization)
            ->active()
            ->pluck('user_id')
            ->map(fn(mixed $id) => (int) $id)
            ->all());

        $managed = $this->managed($organization, array_keys(array_filter($roles, fn(string $role) => $role === DefaultOrganizationRoles::MANAGER)));

        $recipients = [];

        foreach (User::query()->whereKey(array_keys($roles))->orderBy('id')->get() as $user) {
            $isManager = $roles[$user->id] === DefaultOrganizationRoles::MANAGER;
            $memberIds = $isManager
                ? array_values(array_intersect($managed[$user->id]['memberIds'] ?? [], $activeMemberIds))
                : $activeMemberIds;

            if ($memberIds !== []) {
                $recipients[] = [
                    'user'       => $user,
                    'role'       => $roles[$user->id],
                    'memberIds'  => $memberIds,
                    'projectIds' => $isManager ? $managed[$user->id]['projectIds'] : null,
                ];
            }
        }

        return $recipients;
    }

    /**
     * @param list<int> $managerIds
     * @return array<int, array{memberIds: list<int>, projectIds: list<int>}> per manager, the projects they belong to and the member ids on them
     */
    private function managed(Organization $organization, array $managerIds): array
    {
        if ($managerIds === []) {
            return [];
        }

        return DB::table('project_user as managed')
            ->join('project_user as member', function ($join): void {
                $join->on('member.project_id', '=', 'managed.project_id')
                    ->on('member.organization_id', '=', 'managed.organization_id');
            })
            ->where('managed.organization_id', $organization->id)
            ->whereIn('managed.user_id', $managerIds)
            ->distinct()
            ->select(['managed.user_id as manager_id', 'managed.project_id', 'member.user_id as member_id'])->get()
            ->groupBy(fn(object $row) => (int) $row->manager_id)
            ->map(fn(Collection $rows) => [
                'memberIds'  => array_values($rows->map(fn(object $row) => (int) $row->member_id)->unique()->all()),
                'projectIds' => array_values($rows->map(fn(object $row) => (int) $row->project_id)->unique()->all()),
            ])
            ->all();
    }
}
