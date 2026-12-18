<?php

declare(strict_types = 1);

namespace App\Actions\Users;

use App\Actions\Members\ClearReportingLinesForMember;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Notifications\OrganizationOwnershipTransferred;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeleteAccount
{
    public function __construct(private readonly ClearReportingLinesForMember $clearReportingLinesForMember) {}

    /**
     * Permission caches are cleared after the commit, so a request arriving
     * in between cannot cache the new owner's old role.
     *
     * @param  array<int, int>  $newOwnerIds  new owner's user id, keyed by organization id
     */
    public function handle(User $user, array $newOwnerIds): void
    {
        $transfers = DB::transaction(function () use ($user, $newOwnerIds): array {
            $organizations = $user->ownedOrganizationsRequiringTransfer()->cursor()->collect();

            $memberships = OrganizationUser::query()
                ->whereIn('organization_id', $organizations->map(fn(Organization $organization): int => $organization->id)->all())
                ->whereIn('user_id', [$user->id, ...array_values($newOwnerIds)])
                ->orderBy('id')
                ->lockForUpdate()
                ->get();

            $newOwners = User::query()
                ->select(['id', 'name', 'email'])
                ->findMany(array_values($newOwnerIds))
                ->keyBy('id');

            $transfers = [];

            foreach ($organizations as $organization) {
                $newOwnerId = $newOwnerIds[$organization->id] ?? null;

                $ownerMembership     = $memberships->first(fn(OrganizationUser $membership): bool => $membership->organization_id === $organization->id && $membership->user_id === $user->id);
                $candidateMembership = $memberships->first(fn(OrganizationUser $membership): bool => $membership->organization_id === $organization->id && $membership->user_id === $newOwnerId);

                if (!$ownerMembership?->hasRole(DefaultOrganizationRoles::OWNER)) {
                    throw new AuthorizationException();
                }

                if ($newOwnerId === $user->id || $candidateMembership === null || $candidateMembership->isDeactivated()) {
                    throw ValidationException::withMessages([
                        "new_owners.{$organization->id}" => __('Choose an active member to become the new owner of :organization.', ['organization' => $organization->name]),
                    ]);
                }

                $transfers[] = [$organization, $candidateMembership, $newOwners->get($newOwnerId)];
            }

            foreach ($transfers as [$organization, $candidateMembership, $newOwner]) {
                $candidateMembership->update(['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::OWNER)]);
                $this->clearReportingLinesForMember->handle($organization, $newOwner);

                $newOwner->notify(new OrganizationOwnershipTransferred(
                    $organization,
                    $user->name,
                    $newOwner->name,
                    isNewOwner: true,
                    previousOwnerDeletedAccount: true,
                )->afterCommit());
            }

            $user->delete();

            return $transfers;
        });

        foreach ($transfers as [$organization, , $newOwner]) {
            $newOwner->refreshOrganizationPermissions($organization);
        }
    }
}
