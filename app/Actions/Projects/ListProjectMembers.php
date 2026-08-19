<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\ProjectMemberResource;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ListProjectMembers
{
    /** @return Collection<int, array<string, mixed>> */
    public function handle(Project $project): Collection
    {
        /** @var Collection<int, string> $joinedAtByUserId */
        $joinedAtByUserId = DB::table('project_user')
            ->where('project_id', $project->id)
            ->pluck('created_at', 'user_id');

        if ($joinedAtByUserId->isEmpty()) {
            return collect();
        }

        return User::query()
            ->whereIn('id', $joinedAtByUserId->keys())
            ->orderBy('name')
            ->get()
            ->map(
                fn(User $user) => new ProjectMemberResource($user, $joinedAtByUserId->get($user->id))->resolve()
            );
    }
}
