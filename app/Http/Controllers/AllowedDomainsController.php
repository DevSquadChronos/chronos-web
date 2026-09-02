<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\AllowedDomains\StoreRequest;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class AllowedDomainsController
{
    public function store(StoreRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $isCustom = $request->isCustomRole();

        OrganizationAllowedDomain::query()->create([
            'organization_id'    => $organization->id,
            'domain'             => $request->normalizedDomain(),
            'default_role'       => $isCustom ? DefaultOrganizationRoles::CUSTOM : $request->string('default_role')->value(),
            'custom_permissions' => $isCustom ? $request->array('permissions') : null,
            'created_by'         => $request->user()->id,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Domain added.')]);

        return back();
    }
}
