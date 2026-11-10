<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\TimeEntries\CreateTimeEntry;
use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Http\Requests\Api\TimeEntries\StoreTimeEntryRequest;
use App\Http\Resources\Api\TimeEntryResource;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class StoreTimeEntryController
{
    public function __invoke(StoreTimeEntryRequest $request, Organization $organization, CreateTimeEntry $createTimeEntry, OverwriteOverlappingEntries $overwrite): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();

        /** @var TimeEntry $entry */
        $entry = DB::transaction(function () use ($request, $member, $createTimeEntry, $overwrite): TimeEntry {
            if ($request->overwrites()) {
                $overwrite->handle($member, $member, $request->startedAt(), $request->endedAt(), $request->string('reason')->toString());
            }

            return $createTimeEntry->handle($member, $member, [
                'started_at'     => $request->startedAt(),
                'ended_at'       => $request->endedAt(),
                'project_id'     => $request->integer('project_id'),
                'task_id'        => $request->integer('task_id'),
                'new_task_title' => $request->string('new_task_title')->toString(),
                'reason'         => $request->string('reason')->toString(),
            ]);
        });

        return response()->json(['entry' => new TimeEntryResource($entry->load(['project', 'task']))], 201);
    }
}
