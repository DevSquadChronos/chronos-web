<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External\Activity;

use App\Http\Requests\Api\External\Activity\WorklogRequest;
use App\Http\Resources\Api\External\TimeEntryResource;
use App\Models\TimeEntry;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class WorklogController
{
    public function __invoke(WorklogRequest $request): AnonymousResourceCollection
    {
        $format = new TimeEntry()->getDateFormat();

        $entries = TimeEntry::query()
            ->withLatestAdjustment()
            ->with(['project:id,name', 'task:id,title'])
            ->whereNotNull('ended_at')
            ->where('started_at', '>=', $request->from()->format($format))
            ->where('started_at', '<', $request->to()->format($format))
            ->when($request->memberId(), fn($query, int $memberId) => $query->where('user_id', $memberId))
            ->orderBy('started_at')
            ->orderBy('id')
            ->cursorPaginate($request->perPage())
            ->withQueryString();

        return TimeEntryResource::collection($entries);
    }
}
