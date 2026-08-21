<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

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

    public function forProjectMembersListing(Project $project): self
    {
        $memberIds = DB::table('project_user')->where('project_id', $project->id)->pluck('user_id');

        return $this
            ->whereIn('id', $memberIds)
            ->orderBy('name');
    }

    public function forAvailableProjectMembersListing(Project $project, ?string $search): self
    {
        $memberIds = DB::table('project_user')->where('project_id', $project->id)->pluck('user_id');

        return $this
            ->whereNotIn('users.id', $memberIds)
            ->when($search, fn(self $query, string $search) => $query->search($search))
            ->orderBy('name');
    }
}
