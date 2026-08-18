<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Http\Resources\MemberResource;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

class ListActiveMembers
{
    /**
     * @param  Collection<string, Role>  $roles
     * @return LengthAwarePaginator<int, mixed>
     */
    public function handle(Organization $organization, Collection $roles, User $actor): LengthAwarePaginator
    {
        return $organization->users()
            ->orderBy('name')
            ->paginate(15, ['*'], 'membersPage')
            ->onEachSide(1)
            ->through(fn($user) => new MemberResource($user, $roles, $actor, $organization)->resolve())
            ->withQueryString();
    }
}
