<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\OrganizationStoreRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class OnboardingController
{
    public function create(): Response | RedirectResponse
    {
        if (auth()->user()?->current_organization_id !== null) {
            return to_route('dashboard');
        }

        return Inertia::render('onboarding/organization');
    }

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
