<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Http\Requests\OrganizationStoreRequest;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class OnboardingController
{
    public function create(): Response | RedirectResponse
    {
        $organization = auth()->user()?->currentOrganization;

        if ($organization !== null) {
            return to_route('dashboard', ['organization' => $organization->slug]);
        }

        return Inertia::render('onboarding/organization');
    }

    public function store(OrganizationStoreRequest $request): RedirectResponse
    {
        $user         = $request->user();
        $organization = null;

        try {
            DB::transaction(function () use ($request, $user, &$organization) {
                $organization = Organization::create($request->validated());

                $organization->addOwner($user);
            });
        } catch (Throwable $exception) {
            report($exception);

            return back()->withErrors(['name' => 'We could not create your organization. Please try again.']);
        }

        return to_route('dashboard', ['organization' => $organization->slug]);
    }
}
