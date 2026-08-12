<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\Onboarding\OrganizationStoreRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController
{
    /**
     * Show the form to name the user's first organization.
     */
    public function create(): Response | RedirectResponse
    {
        if (auth()->user()?->current_organization_id !== null) {
            return to_route('dashboard');
        }

        return Inertia::render('onboarding/organization');
    }

    /**
     * Create the user's first organization and make them its owner.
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
