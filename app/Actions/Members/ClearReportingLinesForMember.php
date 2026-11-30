<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

class ClearReportingLinesForMember
{
    public function handle(Organization $organization, User $member): void
    {
        OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where(function (Builder $query) use ($member): void {
                $query
                    ->where('user_id', $member->id)
                    ->orWhere('reports_to_user_id', $member->id);
            })
            ->whereNotNull('reports_to_user_id')
            ->update(['reports_to_user_id' => null]);
    }
}
