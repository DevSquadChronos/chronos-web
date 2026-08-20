<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Http\Resources\AvailableMemberResource;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ListAvailableMembers
{
    private const int PER_PAGE = 20;

    /** @return LengthAwarePaginator<int, mixed> */
    public function handle(Organization $organization, Project $project, ?string $search): LengthAwarePaginator
    {
        $memberIds = DB::table('project_user')
            ->where('project_id', $project->id)
            ->pluck('user_id');

        return $organization->users()
            ->whereNotIn('users.id', $memberIds)
            ->when($search, fn($query, $search) => $query->search($search))
            ->orderBy('name')
            ->paginate(self::PER_PAGE, ['*'], 'availablePage')
            ->withQueryString()
            ->through(fn(User $user) => AvailableMemberResource::forUser($user));
    }
}
