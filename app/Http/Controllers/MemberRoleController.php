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

        $membership = OrganizationUser::query()
            ->where('organization_id', $organization->id)
            ->where('user_id', $user->id)
            ->firstOrFail();

        $membership->update(['role' => $request->validated('role')]);

        $user->refreshOrganizationPermissions($organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role updated.')]);

        if ($request->user()->can('updateMemberRole', [$organization, $membership])) {
            return back();
        }

        return to_route('members.index', ['organization' => $organization->slug]);
    }
}
