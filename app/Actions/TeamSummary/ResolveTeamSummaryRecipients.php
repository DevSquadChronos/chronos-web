<?php

declare(strict_types = 1);

namespace App\Actions\TeamSummary;

use App\Models\Organization;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

/**
 * Who gets an organization's weekly team summary and whose rows each of them sees:
 * owners and admins see every active member, managers see the active members of
 * the projects they belong to. People who turned the summary off are left out.
 */
class ResolveTeamSummaryRecipients
{
    /**
     * @return list<array{user: User, role: string, memberIds: list<int>}>
     */
    public function handle(Organization $organization): array
    {
        /** @var array<int, string> $roles */
        $roles = DB::table('organization_user')
            ->join('roles', 'roles.id', '=', 'organization_user.role_id')
            ->leftJoin('member_preferences', 'member_preferences.user_id', '=', 'organization_user.user_id')
            ->where('organization_user.organization_id', $organization->id)
            ->whereNull('organization_user.deactivated_at')
            ->whereIn('roles.slug', [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN, DefaultOrganizationRoles::MANAGER])
            ->whereRaw('COALESCE(member_preferences.weekly_team_summary_enabled, 1) = 1')
            ->pluck('roles.slug', 'organization_user.user_id')
            ->all();

        if ($roles === []) {
            return [];
        }

        $activeMemberIds = array_values(DB::table('organization_user')
            ->where('organization_id', $organization->id)
            ->whereNull('deactivated_at')
            ->pluck('user_id')
            ->map(fn(mixed $id) => (int) $id)
            ->all());

        $managedMemberIds = $this->managedMemberIds($organization, array_keys(array_filter($roles, fn(string $role) => $role === DefaultOrganizationRoles::MANAGER)));

        $recipients = [];

        foreach (User::query()->whereKey(array_keys($roles))->orderBy('id')->get() as $user) {
            $memberIds = $roles[$user->id] === DefaultOrganizationRoles::MANAGER
                ? array_values(array_intersect($managedMemberIds[$user->id] ?? [], $activeMemberIds))
                : $activeMemberIds;

            if ($memberIds !== []) {
                $recipients[] = ['user' => $user, 'role' => $roles[$user->id], 'memberIds' => $memberIds];
            }
        }

        return $recipients;
    }

    /**
     * @param list<int> $managerIds
     * @return array<int, list<int>> member ids sharing a project with each manager
     */
    private function managedMemberIds(Organization $organization, array $managerIds): array
    {
        if ($managerIds === []) {
            return [];
        }

        $managed = [];

        DB::table('project_user as managed')
            ->join('project_user as member', function ($join): void {
                $join->on('member.project_id', '=', 'managed.project_id')
                    ->on('member.organization_id', '=', 'managed.organization_id');
            })
            ->where('managed.organization_id', $organization->id)
            ->whereIn('managed.user_id', $managerIds)
            ->distinct()
            ->get(['managed.user_id as manager_id', 'member.user_id as member_id'])
            ->each(function (object $row) use (&$managed): void {
                $managed[(int) $row->manager_id][] = (int) $row->member_id;
            });

        return $managed;
    }
}
