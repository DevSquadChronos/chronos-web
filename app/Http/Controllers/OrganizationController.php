<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\OrganizationStoreRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

class OrganizationController
{
    /**
     * Create a new organization owned by the user, and make it their current one.
     */
    public function store(OrganizationStoreRequest $request): RedirectResponse
    {
        $user = $request->user();

        DB::transaction(function () use ($request, $user) {
            $organization = Organization::create($request->validated());

            $organization->addOwner($user);

            $user->update(['current_organization_id' => $organization->id]);
        });

        return to_route('dashboard');
    }
}
