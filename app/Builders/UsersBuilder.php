<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Enums\MemberStatus;
use App\Models\Organization;
use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * @extends Builder<User>
 */
class UsersBuilder extends Builder
{
    public function forOrganizationMembersListing(?string $search, ?string $role, ?MemberStatus $status, ?string $sortDirection): self
    {
        $sortDirection = in_array($sortDirection, ['asc', 'desc'], true) ? $sortDirection : null;

        return $this
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->when($role, fn(self $query, string $role) => $query->whereIn('organization_user.role_id', Role::query()->select('id')->where('slug', $role)))
            ->when(
                $status !== MemberStatus::All,
                fn(self $query) => $query->when(
                    $status === MemberStatus::Deactivated,
                    fn(self $query) => $query->whereNotNull('organization_user.deactivated_at'),
                    fn(self $query) => $query->whereNull('organization_user.deactivated_at')
                )
            )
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
            ->whereIn('users.id', $memberIds)
            ->activeInCurrentOrganization()
            ->orderBy('name');
    }

    /** @param  array<int, int>  $memberIds */
    public function forAvailableProjectMembersListing(array $memberIds, ?string $search): self
    {
        return $this
            ->whereNotIn('users.id', $memberIds)
            ->whereNull('organization_user.deactivated_at')
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->orderBy('name');
    }

    public function activeInCurrentOrganization(): self
    {
        /** @var Organization|null $organization */
        $organization = tenant();

        return $this->whereIn('users.id', function (QueryBuilder $query) use ($organization): void {
            $query->select('user_id')
                ->from('organization_user')
                ->where('organization_id', $organization?->id)
                ->whereNull('deactivated_at');
        });
    }
}
