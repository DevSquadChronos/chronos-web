<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\TimeEntriesRequest;
use App\Models\Organization;
use App\Models\TimeEntry;
use Illuminate\Http\JsonResponse;

class TimeEntriesController
{
    private const int MAX_ENTRIES = 500;

    public function __invoke(TimeEntriesRequest $request, Organization $organization): JsonResponse
    {
        $userId = $request->user()->id;
        $window = $request->window();

        $entries = $organization->run(fn(): array => TimeEntry::query()
            ->with(['project', 'task'])
            ->where('user_id', $userId)
            ->where('started_at', '>=', $window['from'])
            ->where('started_at', '<', $window['to'])
            ->orderBy('started_at')
            ->limit(self::MAX_ENTRIES)
            ->get()
            ->map(fn(TimeEntry $entry): array => [
                'id'              => $entry->id,
                'started_at'      => $entry->started_at->toIso8601ZuluString('millisecond'),
                'ended_at'        => $entry->ended_at?->toIso8601ZuluString('millisecond'),
                'tracked_seconds' => $entry->tracked_seconds,
                'project'         => [
                    'id'   => $entry->project->id,
                    'name' => $entry->project->name,
                ],
                'task' => $entry->task === null ? null : [
                    'id'    => $entry->task->id,
                    'title' => $entry->task->title,
                ],
            ])
            ->all());

        return response()->json(['entries' => $entries]);
    }
}
