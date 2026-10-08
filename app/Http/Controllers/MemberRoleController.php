<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMemberRoleRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MemberRoleController
{
    public function update(UpdateMemberRoleRequest $request, User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $membership = OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $membership->update(['role_id' => $organization->roleIdFor($request->string('role')->value())]);

        $user->refreshOrganizationPermissions($organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role updated successfully.')]);

        return back();
    }
}
