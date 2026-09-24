<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\TimeEntriesRequest;
use App\Http\Resources\Api\TimeEntryResource;
use App\Models\Organization;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

class TimeEntriesController
{
    private const int MAX_ENTRIES = 500;

    public function __invoke(TimeEntriesRequest $request, Organization $organization): JsonResponse
    {
        $userId = $request->user()->id;
        $window = $request->window();

        /** @var Collection<int, TimeEntry> $entries */
        $entries = $organization->run(fn(): Collection => TimeEntry::query()
            ->with(['project', 'task'])
            ->where('user_id', $userId)
            ->where('started_at', '>=', $window['from'])
            ->where('started_at', '<', $window['to'])
            ->orderBy('started_at')
            ->limit(self::MAX_ENTRIES)
            ->get());

        return response()->json([
            'entries' => TimeEntryResource::collection($entries),
        ]);
    }
}
