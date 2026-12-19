<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External\Activity;

use App\Builders\TimeEntriesBuilder;
use App\Http\Requests\Api\External\Activity\WorklogRequest;
use App\Http\Resources\Api\External\TimeEntryResource;
use App\Models\TimeEntry;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WorklogController
{
    public function __invoke(WorklogRequest $request): AnonymousResourceCollection
    {
        $entries = TimeEntry::query()
            ->withLatestAdjustment()
            ->with(['project:id,name', 'task:id,title'])
            ->whereNotNull('ended_at')
            ->startedBetween($request->from(), $request->to())
            ->when($request->memberId(), fn(TimeEntriesBuilder $query, int $memberId): TimeEntriesBuilder => $query->where('user_id', $memberId))
            ->orderBy('started_at')
            ->orderBy('id')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return TimeEntryResource::collection($entries);
    }
}
