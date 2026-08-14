<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Contracts\HasOrganizationPermissions;
use App\Enums\OrganizationPermission;
use App\Enums\OrganizationRole;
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

        $tenantRoles = $organization->run(fn() => Role::with('rolePermissions')->orderBy('slug')->get());

        $roles = collect([OrganizationRole::Owner])->concat($tenantRoles);

        return Inertia::render('roles', [
            'permissions' => collect(OrganizationPermission::cases())
                ->map(fn(OrganizationPermission $permission) => [
                    'key'         => $permission->value,
                    'label'       => $permission->label(),
                    'description' => $permission->description(),
                ])
                ->all(),
            'roles' => $roles
                ->map(fn(HasOrganizationPermissions $role) => [
                    'value'       => $role instanceof OrganizationRole ? $role->value : $role->slug,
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
