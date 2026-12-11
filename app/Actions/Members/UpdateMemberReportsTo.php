<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;

class UpdateMemberReportsTo
{
    public function handle(Organization $organization, User $member, ?int $reportsToUserId): void
    {
        OrganizationUser::query()
            ->forMember($organization, $member)
            ->firstOrFail()
            ->update(['reports_to_user_id' => $reportsToUserId]);
    }
}
