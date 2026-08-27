<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\AllowedDomains\StoreRequest;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AllowedDomainsController
{
    public function store(StoreRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $role = $request->isCustomRole()
            ? $this->createRole($organization, $request)
            : $request->string('default_role')->value();

        OrganizationAllowedDomain::query()->create([
            'organization_id' => $organization->id,
            'domain'          => $request->normalizedDomain(),
            'default_role'    => $role,
            'created_by'      => $request->user()->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Domain added.')]);

        return back();
    }

    private function createRole(Organization $organization, StoreRequest $request): string
    {
        return $organization->run(function () use ($request): string {
            $role = Role::create([
                'name' => $request->string('custom_role_name')->trim()->value(),
                'slug' => Role::generateUniqueSlug($request->string('custom_role_name')->trim()->value()),
            ]);

            foreach ($request->array('permissions') as $permission) {
                $role->rolePermissions()->create(['permission' => $permission]);
            }

            return $role->slug;
        });
    }
}
