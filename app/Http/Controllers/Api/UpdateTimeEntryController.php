<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\TimeEntries\CountScreenshotsOutsideEntry;
use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Actions\TimeEntries\UpdateTimeEntry;
use App\Http\Requests\Api\TimeEntries\UpdateTimeEntryRequest;
use App\Http\Resources\Api\TimeEntryResource;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class UpdateTimeEntryController
{
    public function __invoke(UpdateTimeEntryRequest $request, Organization $organization, UpdateTimeEntry $updateTimeEntry, OverwriteOverlappingEntries $overwrite, CountScreenshotsOutsideEntry $countScreenshotsOutside): JsonResponse
    {
        /** @var User $member */
        $member = $request->user();
        $entry  = $request->entry();

        DB::transaction(function () use ($request, $member, $entry, $updateTimeEntry, $overwrite): void {
            if ($request->overwrites()) {
                $overwrite->handle($member, $member, $request->startedAt(), $request->endedAt(), $request->string('reason')->toString(), $entry);
            }

            $updateTimeEntry->handle($entry, $member, [
                'started_at'     => $request->startedAt(),
                'ended_at'       => $request->endedAt(),
                'project_id'     => $request->integer('project_id'),
                'task_id'        => $request->integer('task_id'),
                'new_task_title' => $request->string('new_task_title')->toString(),
                'reason'         => $request->string('reason')->toString(),
            ]);
        });

        $entry->refresh()->load(['project', 'task']);

        return response()->json([
            'entry' => new TimeEntryResource($entry),
            'meta'  => ['screenshots_outside_range' => $countScreenshotsOutside->handle($entry)],
        ]);
    }
}
