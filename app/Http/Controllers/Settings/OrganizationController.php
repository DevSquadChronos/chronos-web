<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Http\Requests\Settings\OrganizationDeleteRequest;
use App\Http\Requests\Settings\OrganizationUpdateRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController
{
    use AuthorizesRequests;

    public function edit(): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('update', $organization);

        return Inertia::render('settings/organization', [
            'organization' => new OrganizationResource($organization)->resolve(),
        ]);
    }

    public function update(OrganizationUpdateRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $organization->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Organization updated.')]);

        return to_route('organization.edit', ['organization' => $organization->slug]);
    }

    public function destroy(OrganizationDeleteRequest $request): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        $actor = $request->user();

        /** @var array<int, Organization|null> $reassignments */
        $reassignments = $organization->users()->get()
            ->filter(fn(User $user) => $user->current_organization_id === $organization->id)
            ->mapWithKeys(function (User $user) use ($organization) {
                $nextOrganization = $user->organizations()
                    ->where('organizations.id', '!=', $organization->id)
                    ->oldest('organizations.created_at')
                    ->first();

                return [$user->id => $nextOrganization];
            })
            ->all();

        $organization->delete();

        foreach ($reassignments as $userId => $nextOrganization) {
            $user = $userId === $actor->id ? $actor : User::query()->find($userId);

            $user?->update(['current_organization_id' => $nextOrganization?->id]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Organization deleted.')]);

        $actorNextOrganization = $reassignments[$actor->id] ?? null;

        return $actorNextOrganization !== null
            ? redirect($actorNextOrganization->dashboardUrl())
            : to_route('onboarding.organization.create');
    }
}
