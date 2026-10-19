<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\TaskPinRequest;
use App\Models\Organization;
use App\Models\TaskPin;
use Illuminate\Http\JsonResponse;

class UnpinTaskController
{
    public function __invoke(TaskPinRequest $request, Organization $organization): JsonResponse
    {
        $task = $request->task();

        TaskPin::query()
            ->where('user_id', $request->user()->id)
            ->where('task_id', $task->id)
            ->whereDate('pinned_on', $request->today())
            ->delete();

        return response()->json(['task_id' => $task->id, 'pinned_today' => false]);
    }
}
