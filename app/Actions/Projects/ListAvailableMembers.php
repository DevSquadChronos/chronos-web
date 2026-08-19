<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\AvailableMemberResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ListAvailableMembers
{
    private const int LIMIT = 50;

    /** @return Collection<int, array<string, mixed>> */
    public function handle(Organization $organization, Project $project, ?string $search): Collection
    {
        $memberIds = DB::table('project_user')
            ->where('project_id', $project->id)
            ->pluck('user_id');

        return $organization->users()
            ->whereNotIn('users.id', $memberIds)
            ->when($search, fn($query, $search) => $query->search($search))
            ->orderBy('name')
            ->limit(self::LIMIT)
            ->get()
            ->map(fn(User $user) => new AvailableMemberResource($user)->resolve());
    }
}
