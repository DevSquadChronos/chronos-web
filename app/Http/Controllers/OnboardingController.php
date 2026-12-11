<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Organizations\CreateOrganization;
use App\Http\Requests\OrganizationStoreRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OnboardingController
{
    public function create(): Response | RedirectResponse
    {
        $user         = auth()->user();
        $organization = $user?->currentOrganization;

        if (!is_null($organization) && $user->isMemberOf($organization)) {
            return redirect($organization->dashboardUrl());
        }

        return Inertia::render('onboarding/organization');
    }

    public function store(OrganizationStoreRequest $request, CreateOrganization $createOrganization): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        try {
            $organization = $createOrganization->handle($request->validated(), $user);
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['name' => __('We could not create your organization. Please try again.')]);
        }

        return redirect($organization->dashboardUrl());
    }
}
