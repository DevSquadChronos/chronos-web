<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<User>
 */
class UsersBuilder extends Builder
{
    public function forOrganizationMembersListing(?string $search, ?string $role, ?string $sortDirection): self
    {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return $this
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->when($role, fn(self $query, string $role) => $query->where('organization_user.role', $role))
            ->when(
                $sortDirection,
                fn(self $query, string $sortDirection) => $query->orderBy('organization_user.created_at', $sortDirection)->orderBy('name'),
                fn(self $query)                        => $query->orderBy('name')
            );
    }

    /** @param  array<int, int>  $memberIds */
    public function forProjectMembersListing(array $memberIds): self
    {
        return $this
            ->whereIn('id', $memberIds)
            ->orderBy('name');
    }

    /** @param  array<int, int>  $memberIds */
    public function forAvailableProjectMembersListing(array $memberIds, ?string $search): self
    {
        return $this
            ->whereNotIn('users.id', $memberIds)
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->orderBy('name');
    }
}
