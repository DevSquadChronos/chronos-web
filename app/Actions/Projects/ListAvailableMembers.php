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

    /** @return array{members: Collection<int, array<string, mixed>>, truncated: bool} */
    public function handle(Organization $organization, Project $project, ?string $search): array
    {
        $memberIds = DB::table('project_user')
            ->where('project_id', $project->id)
            ->pluck('user_id');

        $users = $organization->users()
            ->whereNotIn('users.id', $memberIds)
            ->when($search, fn($query, $search) => $query->search($search))
            ->orderBy('name')
            ->limit(self::LIMIT + 1)
            ->get();

        $truncated = $users->count() > self::LIMIT;

        return [
            'members'   => $users->take(self::LIMIT)->map(fn(User $user) => AvailableMemberResource::forUser($user))->values(),
            'truncated' => $truncated,
        ];
    }
}
