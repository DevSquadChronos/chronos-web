<?php

declare(strict_types = 1);

namespace App\Actions\Members;

use App\Http\Resources\GitRemoteEventResource;
use App\Models\GitRemoteEvent;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

class ListMemberGitRemoteEvents
{
    public const int PER_PAGE = 15;

    /** @return LengthAwarePaginator<int, array<mixed>> */
    public function handle(User $member): LengthAwarePaginator
    {
        return GitRemoteEvent::query()
            ->forMember($member)
            ->paginate(self::PER_PAGE, ['*'], 'gitPage')
            ->onEachSide(1)
            ->withQueryString()
            ->through(fn(GitRemoteEvent $event) => new GitRemoteEventResource($event)->resolve());
    }
}
