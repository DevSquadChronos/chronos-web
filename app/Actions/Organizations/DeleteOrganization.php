<?php

declare(strict_types = 1);

namespace App\Actions\Organizations;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\DB;

class DeleteOrganization
{
    public function handle(Organization $organization, User $actor): ?Organization
    {
        $users = $organization->users()
            ->where('current_organization_id', $organization->id)
            ->with([
                'organizations' => fn(Relation $query) => $query
                    ->whereKeyNot($organization)
                    ->oldest('organizations.created_at'),
            ])
            ->get();

        $actorUser = $users->first(fn(User $user) => $user->is($actor));

        /** @var Organization|null $actorNextOrganization */
        $actorNextOrganization = $actorUser?->organizations->first();

        DB::transaction(function () use ($organization, $users) {
            foreach ($users as $user) {
                /** @var Organization|null $nextOrganization */
                $nextOrganization = $user->organizations->first();

                $user->update([
                    'current_organization_id' => $nextOrganization?->id,
                ]);
            }

            $organization->delete();
        });

        return $actorNextOrganization;
    }
}
