<?php

declare(strict_types = 1);

namespace App\Actions\Organizations;

use App\Actions\Members\ClearReportingLinesForMember;
use App\Models\Organization;
use App\Models\OrganizationUser;
use App\Models\User;
use App\Notifications\OrganizationOwnershipTransferred;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class TransferOrganizationOwnership
{
    public function __construct(private readonly ClearReportingLinesForMember $clearReportingLinesForMember) {}

    /**
     * Both memberships are locked and re-checked inside the transaction, so two
     * concurrent transfers can never leave the organization with zero or two owners.
     */
    public function handle(Organization $organization, User $currentOwner, User $newOwner): void
    {
        DB::transaction(function () use ($organization, $currentOwner, $newOwner): void {
            $memberships = OrganizationUser::query()
                ->where('organization_id', $organization->id)
                ->whereIn('user_id', [$currentOwner->id, $newOwner->id])
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('user_id');

            $ownerMembership     = $memberships->get($currentOwner->id);
            $candidateMembership = $memberships->get($newOwner->id);

            if (!$ownerMembership?->hasRole(DefaultOrganizationRoles::OWNER)) {
                throw new AuthorizationException();
            }

            if ($currentOwner->is($newOwner) || $candidateMembership === null || $candidateMembership->isDeactivated()) {
                throw ValidationException::withMessages([
                    'user_id' => __('The selected member can no longer become the owner.'),
                ]);
            }

            $candidateMembership->update(['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::OWNER)]);
            $this->clearReportingLinesForMember->handle($organization, $newOwner);
            $ownerMembership->update(['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::ADMIN)]);

            $newOwner->notify(new OrganizationOwnershipTransferred($organization, $currentOwner->name, $newOwner->name, isNewOwner: true)->afterCommit());
            $currentOwner->notify(new OrganizationOwnershipTransferred($organization, $currentOwner->name, $newOwner->name, isNewOwner: false)->afterCommit());
        });

        $currentOwner->refreshOrganizationPermissions($organization);
        $newOwner->refreshOrganizationPermissions($organization);
    }
}
