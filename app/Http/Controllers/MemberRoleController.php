<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Members\ClearReportingLinesForMember;
use App\Http\Requests\UpdateMemberRoleRequest;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MemberRoleController
{
    public function update(UpdateMemberRoleRequest $request, User $user, ClearReportingLinesForMember $clearReportingLinesForMember): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $membership = OrganizationUser::query()->forMember($organization, $user)->firstOrFail();

        $newRoleSlug = $request->string('role')->value();

        $membership->update(['role_id' => $organization->roleIdFor($newRoleSlug)]);

        if ($newRoleSlug !== DefaultOrganizationRoles::MANAGER) {
            $clearReportingLinesForMember->handle($organization, $user);
        }

        $user->refreshOrganizationPermissions($organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role updated successfully.')]);

        return back();
    }
}
