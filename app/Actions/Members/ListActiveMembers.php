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
    public function handle(
        Organization $organization,
        Collection $roles,
        User $actor,
        ?string $search = null,
        ?string $role = null,
        ?string $sortDirection = null,
    ): LengthAwarePaginator {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return $organization->users()
            ->when($search, fn($query, $search) => $query->search($search))
            ->when($role, fn($query, $role) => $query->where('organization_user.role', $role))
            ->when(
                $sortDirection,
                fn($query, $sortDirection) => $query->orderBy('organization_user.created_at', $sortDirection)->orderBy('name'),
                fn($query)                 => $query->orderBy('name')
            )
            ->paginate(15, ['*'], 'membersPage')
            ->onEachSide(1)
            ->through(fn($user) => new MemberResource($user, $roles, $actor, $organization)->resolve())
            ->withQueryString();
    }
}
