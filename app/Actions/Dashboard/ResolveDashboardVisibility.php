<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\DB;

class ResolveDashboardVisibility
{
    /**
     * @return array{projectIds: ?array<int, int>, userIds: ?array<int, int>, canFilterByPerson: bool, canFilterByRole: bool}
     */
    public function handle(Organization $organization, User $actor): array
    {
        $role = OrganizationUser::query()->forMember($organization, $actor)->value('role');

        if (in_array($role, [DefaultOrganizationRoles::OWNER, DefaultOrganizationRoles::ADMIN], true)) {
            return ['projectIds' => null, 'userIds' => null, 'canFilterByPerson' => true, 'canFilterByRole' => true];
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

            return ['projectIds' => $projectIds, 'userIds' => $userIds, 'canFilterByPerson' => true, 'canFilterByRole' => false];
        }

        return ['projectIds' => $projectIds, 'userIds' => [$actor->id], 'canFilterByPerson' => false, 'canFilterByRole' => false];
    }
}
