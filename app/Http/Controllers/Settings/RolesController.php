<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Enums\OrganizationPermission;
use App\Enums\OrganizationRole;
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

        return Inertia::render('settings/roles', [
            'permissions' => collect(OrganizationPermission::cases())
                ->map(fn(OrganizationPermission $permission) => [
                    'key'         => $permission->value,
                    'label'       => $permission->label(),
                    'description' => $permission->description(),
                ])
                ->all(),
            'roles' => collect(OrganizationRole::cases())
                ->map(fn(OrganizationRole $role) => [
                    'value'       => $role->value,
                    'label'       => ucfirst($role->value),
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
