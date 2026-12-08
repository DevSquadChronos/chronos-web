<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Organizations\DeleteOrganization;
use App\Enums\Can;
use App\Http\Requests\Settings\OrganizationDeleteRequest;
use App\Http\Requests\Settings\OrganizationUpdateRequest;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class OrganizationController
{
    use AuthorizesRequests;

    public function edit(Request $request): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('update', $organization);

        return Inertia::render('organization-settings/general', [
            'organization'                  => new OrganizationResource($organization)->resolve(),
            'canManageOrganizationCreation' => $request->user()->can(Can::ManageOrganizationCreation),
        ]);
    }

    public function dangerZone(Request $request): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('delete', $organization);

        /** @var User $owner */
        $owner = $request->user();

        return Inertia::render('organization-settings/danger-zone', [
            'organization'       => new OrganizationResource($organization)->resolve(),
            'transferCandidates' => $organization->activeUsers()
                ->join('roles', 'roles.id', '=', 'organization_user.role_id')
                ->select(['users.id', 'users.name', 'users.email', 'roles.name as role_name'])
                ->whereKeyNot($owner->id)
                ->orderBy('users.name')
                ->get()
                ->map(fn(User $user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'role' => (string) $user->getAttribute('role_name')])
                ->values(),
            'hasPassword' => !is_null($owner->password),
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

    public function destroy(OrganizationDeleteRequest $request, DeleteOrganization $deleteOrganization): RedirectResponse
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $actor */
        $actor = $request->user();

        $actorNextOrganization = $deleteOrganization->handle($organization, $actor);

        Inertia::flash('toast', [
            'type'    => 'success',
            'message' => __('Organization deleted.'),
        ]);

        return $actorNextOrganization instanceof Organization
            ? redirect($actorNextOrganization->dashboardUrl())
            : to_route('onboarding.organization.create');
    }
}
