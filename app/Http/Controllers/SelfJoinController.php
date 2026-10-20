<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\SelfJoin\JoinOrganizationByDomain;
use App\Http\Requests\SelfJoin\StoreRequest;
use App\Models\Organization;
use App\Models\OrganizationAllowedDomain;
use App\Support\SelfJoinOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SelfJoinController
{
    public function __construct(private readonly SelfJoinOffer $offer) {}

    public function create(Request $request): Response | RedirectResponse
    {
        $organizations = $this->offer->for($request->user());

        if ($organizations->isEmpty()) {
            return to_route('home');
        }

        return Inertia::render('onboarding/join', [
            'organizations' => $organizations
                ->map(fn(Organization $organization) => [
                    'id'   => $organization->id,
                    'name' => $organization->name,
                    'slug' => $organization->slug,
                ])
                ->values()
                ->all(),
            'emailDomain' => $request->user()->emailDomain(),
        ]);
    }

    public function store(StoreRequest $request, JoinOrganizationByDomain $join): RedirectResponse
    {
        $user = $request->user();

        $organization = Organization::query()->find($request->integer('organization_id'));

        if (!$organization instanceof Organization) {
            abort(404);
        }

        $allowedDomain = $this->offer->matchFor($user, $organization);

        if (!$allowedDomain instanceof OrganizationAllowedDomain) {
            abort(404);
        }

        $join->handle($organization, $user, $allowedDomain);

        return redirect()->intended($organization->dashboardUrl());
    }
}
