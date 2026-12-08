<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Enums\OrganizationPermission;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/** Active members whose role carries "approve time off", except the requester, in one query. */
class ResolvePtoApprovers
{
    /** @return Collection<int, User> */
    public function handle(Organization $organization, int $exceptUserId): Collection
    {
        return User::query()
            ->whereIn('id', OrganizationUser::query()
                ->inOrganization($organization)
                ->active()
                ->join('role_permissions', 'role_permissions.role_id', '=', 'organization_user.role_id')
                ->where('role_permissions.permission', OrganizationPermission::ApproveTimeOff->value)
                ->where('organization_user.user_id', '!=', $exceptUserId)
                ->select('organization_user.user_id'))
            ->get();
    }
}
