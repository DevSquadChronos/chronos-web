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
}
