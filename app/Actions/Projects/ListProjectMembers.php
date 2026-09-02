<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\ProjectMemberResource;
use App\Models\User;
use Illuminate\Support\Collection;

class ListProjectMembers
{
    /**
     * @param  Collection<int, string>  $joinedAtByUserId
     * @return Collection<int, array<string, mixed>>
     */
    public function handle(Collection $joinedAtByUserId): Collection
    {
        if ($joinedAtByUserId->isEmpty()) {
            return collect();
        }

        return User::forProjectMembersListing($joinedAtByUserId->keys()->all())
            ->get()
            ->map(
                fn(User $user) => ProjectMemberResource::forUser($user, $joinedAtByUserId->get($user->id))
            );
    }
}
