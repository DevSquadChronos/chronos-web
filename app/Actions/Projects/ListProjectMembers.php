<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\ProjectMemberResource;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Collection;

class ListProjectMembers
{
    /**
     * @param  Collection<int, string>  $joinedAtByUserId
     * @param  Collection<string, Role>  $roles
     * @return Collection<int, array<string, mixed>>
     */
    public function handle(Collection $joinedAtByUserId, Collection $roles): Collection
    {
        if ($joinedAtByUserId->isEmpty()) {
            return collect();
        }

        /** @var Organization $organization */
        $organization = tenant();

        return $organization->users()
            ->forProjectMembersListing($joinedAtByUserId->keys()->all())
            ->get()
            ->map(
                fn(User $user) => ProjectMemberResource::forUser($user, $joinedAtByUserId->get($user->id), $roles)
            );
    }
}
