<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateMemberPermissionRequest;
use App\Models\Organization;
use App\Models\OrganizationUserPermissionOverride;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class MemberPermissionController
{
    public function update(UpdateMemberPermissionRequest $request, User $user): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        OrganizationUserPermissionOverride::query()->updateOrCreate(
            [
                'organization_id' => $organization->id,
                'user_id'         => $user->id,
                'permission'      => $request->validated('permission'),
            ],
            [
                'granted' => $request->validated('granted'),
            ],
        );

        $user->refreshOrganizationPermissions($organization);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Permission updated successfully.')]);

        return back();
    }
}
