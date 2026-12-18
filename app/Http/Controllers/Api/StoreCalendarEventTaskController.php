<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\GoogleCalendar\FindOrCreateCalendarEventTask;
use App\Http\Requests\Api\StoreCalendarEventTaskRequest;
use App\Http\Resources\Api\TaskResource;
use App\Models\GoogleCalendarConnection;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarAccessRevoked;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use Illuminate\Http\JsonResponse;

class StoreCalendarEventTaskController
{
    public function __invoke(StoreCalendarEventTaskRequest $request, Organization $organization, FindOrCreateCalendarEventTask $findOrCreateTask): JsonResponse
    {
        /** @var User $user */
        $user       = $request->user();
        $connection = $user->googleCalendarConnection;

        if (is_null($connection)) {
            return response()->json(['message' => __('Connect Google Calendar to track its events.')], 409);
        }

        return $this->eventTaskResponse($request, $user, $connection, $findOrCreateTask);
    }

    /**
     * Revoked Google access answers 409 and Google being down answers 503, each with the exception's own message.
     */
    private function eventTaskResponse(StoreCalendarEventTaskRequest $request, User $user, GoogleCalendarConnection $connection, FindOrCreateCalendarEventTask $findOrCreateTask): JsonResponse
    {
        try {
            $task = $findOrCreateTask->handle($connection, $request->eventId());
        } catch (GoogleCalendarAccessRevoked $exception) {
            return response()->json(['message' => $exception->getMessage()], 409);
        } catch (GoogleCalendarConnectionFailed $exception) {
            return response()->json(['message' => $exception->getMessage()], 503);
        }

        return $this->listedTaskResponse($request, $user, $task);
    }

    /**
     * The task as the member's task list shows it: 201 when it was just created, 200 when it already existed.
     */
    private function listedTaskResponse(StoreCalendarEventTaskRequest $request, User $user, ?Task $task): JsonResponse
    {
        if (!$task instanceof Task) {
            return response()->json(['message' => __('This event is not in your calendar.')], 404);
        }

        $today = $request->today();

        $listedTask = Task::query()
            ->inProjectsForMember($user->id)
            ->selectForListing()
            ->withPinnedForMemberOn($user->id, $today->toDateString())
            ->withTrackedSecondsForMember($user->id, $today->utc(), $today->endOfDay()->utc())
            ->withAllTimeTrackedSecondsForMember($user->id)
            ->withTimeboxForMember($user->id)
            ->whereKey($task->id)
            ->firstOrFail();

        return response()->json(['task' => new TaskResource($listedTask)], $task->wasRecentlyCreated ? 201 : 200);
    }
}
