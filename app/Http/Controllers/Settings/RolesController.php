<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Roles\DeleteRole;
use App\Enums\OrganizationPermission;
use App\Http\Requests\StoreRoleRequest;
use App\Http\Requests\UpdateRolePermissionRequest;
use App\Http\Requests\UpdateRoleRequest;
use App\Http\Resources\OrganizationPermissionResource;
use App\Http\Resources\RoleResource;
use App\Jobs\RefreshRolePermissionsJob;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class RolesController
{
    use AuthorizesRequests;

    public function index(): Response
    {
        $this->authorize('viewAny', Role::class);

        $roles = Role::query()
            ->with('rolePermissions')
            ->orderByRaw(
                'CASE slug
                WHEN ? THEN 0
                WHEN ? THEN 1
                WHEN ? THEN 2
                WHEN ? THEN 3
                ELSE 4
            END',
                [
                    DefaultOrganizationRoles::OWNER,
                    DefaultOrganizationRoles::ADMIN,
                    DefaultOrganizationRoles::MANAGER,
                    DefaultOrganizationRoles::MEMBER,
                ],
            )
            ->orderBy('slug')
            ->get();

        return Inertia::render('roles', [
            'permissions' => OrganizationPermissionResource::collection(OrganizationPermission::cases())->resolve(),
            'roles'       => RoleResource::collection($roles)->resolve(),
        ]);
    }

    /**
     * @throws Throwable
     */
    public function store(StoreRoleRequest $request): RedirectResponse
    {
        DB::transaction(function () use ($request): void {
            $name = $request->validated('name');

            $role = Role::create([
                'name' => $name,
                'slug' => Role::generateUniqueSlug($name),
            ]);

            foreach ($request->validated('permissions', []) as $permission) {
                $role->rolePermissions()->create(['permission' => $permission]);
            }
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role created.')]);

        return back();
    }

    public function update(UpdateRoleRequest $request, Role $role): RedirectResponse
    {
        $role->update(['name' => $request->validated('name')]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role updated.')]);

        return back();
    }

    /**
     * @throws Throwable
     */
    public function updatePermission(UpdateRolePermissionRequest $request, Role $role): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $permission = $request->validated('permission');
        $granted    = $request->boolean('granted');

        DB::transaction(function () use ($role, $permission, $granted): void {
            if ($granted) {
                $role->rolePermissions()->firstOrCreate(['permission' => $permission]);

                return;
            }

            $role->rolePermissions()->where('permission', $permission)->delete();
        });

        RefreshRolePermissionsJob::dispatch($organization, $role->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role permissions updated.')]);

        return back();
    }

    /** @throws Throwable */
    public function destroy(Role $role, DeleteRole $deleteRole): RedirectResponse
    {
        $this->authorize('delete', $role);

        /** @var Organization $organization */
        $organization = tenant();

        $deleteRole->handle($organization, $role);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Role deleted.')]);

        return back();
    }
}
