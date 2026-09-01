<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Enums\OrganizationPermission;
use App\Http\Resources\OrganizationPermissionResource;
use App\Http\Resources\RoleResource;
use App\Models\Organization;
use App\Models\Role;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Inertia\Inertia;
use Inertia\Response;

class RolesController
{
    use AuthorizesRequests;

    public function index(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('viewAny', Role::class);

        $roles = $organization->run(fn() => Role::query()
            ->with('rolePermissions')
            ->where('slug', '!=', DefaultOrganizationRoles::CUSTOM)
            ->orderBy('slug')
            ->get());

        return Inertia::render('roles', [
            'permissions' => OrganizationPermissionResource::collection(OrganizationPermission::cases())->resolve(),
            'roles'       => RoleResource::collection($roles)->resolve(),
        ]);
    }
}
