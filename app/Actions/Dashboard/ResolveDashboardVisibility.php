<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Enums\DashboardScope;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

class ResolveDashboardVisibility
{
    /**
     * @return array{scope: DashboardScope, projectIds: ?array<int, int>, userIds: ?array<int, int>, canFilterByPerson: bool, canFilterByRole: bool}
     */
    public function handle(Organization $organization, User $actor): array
    {
        $role = OrganizationUser::query()->forMember($organization, $actor)->value('role');

        if (in_array($role, [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN], true)) {
            return ['scope' => DashboardScope::Organization, 'projectIds' => null, 'userIds' => null, 'canFilterByPerson' => true, 'canFilterByRole' => true];
        }

        $projectIds = DB::table('project_user')
            ->where('user_id', $actor->id)
            ->pluck('project_id')
            ->all();

        if ($role === DefaultOrganizationRoles::MANAGER) {
            $userIds = DB::table('project_user')
                ->whereIn('project_id', $projectIds)
                ->pluck('user_id')
                ->push($actor->id)
                ->unique()
                ->values()
                ->all();

            return ['scope' => DashboardScope::Projects, 'projectIds' => $projectIds, 'userIds' => $userIds, 'canFilterByPerson' => true, 'canFilterByRole' => false];
        }

        return [
            'scope'             => DashboardScope::Self,
            'projectIds'        => $this->projectsVisibleToMember($actor, $projectIds),
            'userIds'           => [$actor->id],
            'canFilterByPerson' => false,
            'canFilterByRole'   => false,
        ];
    }

    /**
     * Under the self scope the user id list already bounds the data to the member's own
     * entries, so the project list can only ever subtract from it. Widening it to the
     * projects they have tracked time on keeps a member from losing their own work when
     * they were never added to the project they worked on.
     *
     * @param array<int, int> $memberProjectIds
     *
     * @return array<int, int>
     */
    private function projectsVisibleToMember(User $actor, array $memberProjectIds): array
    {
        /** @var array<int, int> $trackedProjectIds */
        $trackedProjectIds = TimeEntry::query()
            ->where('user_id', $actor->id)
            ->distinct()
            ->pluck('project_id')
            ->all();

        /** @var array<int, int> $visible */
        $visible = collect($memberProjectIds)->merge($trackedProjectIds)->unique()->values()->all();

        return $visible;
    }
}
