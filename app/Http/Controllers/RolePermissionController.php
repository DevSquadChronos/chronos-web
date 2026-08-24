<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\UpdateRolePermissionRequest;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class RolePermissionController
{
    public function update(UpdateRolePermissionRequest $request, Role $role): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $permission = $request->validated('permission');
        $granted    = $request->validated('granted');

        if ($granted) {
            $role->rolePermissions()->firstOrCreate(['permission' => $permission]);
        } else {
            $role->rolePermissions()->where('permission', $permission)->delete();
        }

        $organization->users()
            ->wherePivot('role', $role->slug)
            ->get()
            ->each(fn(User $user) => $user->refreshOrganizationPermissions($organization));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role permissions updated.')]);

        return back();
    }
}
