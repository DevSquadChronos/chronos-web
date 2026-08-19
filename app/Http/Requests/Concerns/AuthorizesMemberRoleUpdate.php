<?php

declare(strict_types = 1);

namespace App\Http\Requests\Concerns;

use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;

trait AuthorizesMemberRoleUpdate
{
    public function authorize(): bool
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $targetUser */
        $targetUser = $this->route('user');

        $membership = OrganizationUser::query()->forMember($organization, $targetUser)->first();

        if ($membership === null) {
            return false;
        }

        return $this->user()->can('updateMemberRole', [$organization, $membership]);
    }
}
