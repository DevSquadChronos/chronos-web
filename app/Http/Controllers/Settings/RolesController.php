<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Enums\OrganizationPermission;
use App\Models\Role;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class RolesController
{
    use AuthorizesRequests;

    public function index(Request $request): Response
    {
        $organization = $request->user()->currentOrganization;

        $this->authorize('viewRoles', $organization);

        $roles = $organization->run(fn() => Role::with('rolePermissions')->orderBy('slug')->get());

        return Inertia::render('roles', [
            'permissions' => collect(OrganizationPermission::cases())
                ->map(fn(OrganizationPermission $permission) => [
                    'key'         => $permission->value,
                    'label'       => $permission->label(),
                    'description' => $permission->description(),
                ])
                ->all(),
            'roles' => $roles
                ->map(fn(Role $role) => [
                    'value'       => $role->slug,
                    'label'       => $role->label(),
                    'permissions' => collect(OrganizationPermission::cases())
                        ->mapWithKeys(fn(OrganizationPermission $permission) => [
                            $permission->value => $role->hasPermission($permission),
                        ])
                        ->all(),
                ])
                ->all(),
        ]);
    }
}
