<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External;

use App\Builders\TimeEntriesBuilder;
use App\Http\Requests\Api\External\ListTimeEntriesRequest;
use App\Http\Resources\Api\External\TimeEntryDetailResource;
use App\Models\TimeEntry;
use Carbon\CarbonImmutable;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TimeEntriesController
{
    public function __invoke(ListTimeEntriesRequest $request): AnonymousResourceCollection
    {
        $format = new TimeEntry()->getDateFormat();
        $basis  = $request->string('time_basis', 'started_at')->toString();
        $from   = CarbonImmutable::parse($request->string('from')->toString())->utc();
        $to     = CarbonImmutable::parse($request->string('to')->toString())->utc();

        $entries = TimeEntry::query()
            ->withLatestAdjustment()
            ->with(['user:id,email', 'project:id,name', 'task:id,title,is_from_jira,jira_issue_key'])
            ->when($request->boolean('include_deleted'), fn(TimeEntriesBuilder $query): TimeEntriesBuilder => $query->withTrashed())
            ->where($basis, '>=', $from->format($format))
            ->where($basis, '<', $to->format($format))
            ->when($request->filled('user_id'), fn(TimeEntriesBuilder $query): TimeEntriesBuilder => $query->where('user_id', $request->integer('user_id')))
            ->when($request->filled('project_id'), fn(TimeEntriesBuilder $query): TimeEntriesBuilder => $query->where('project_id', $request->integer('project_id')))
            ->orderBy('started_at')
            ->orderBy('id')
            ->paginate($request->integer('limit', 200));

        return TimeEntryDetailResource::collection($entries);
    }
}
