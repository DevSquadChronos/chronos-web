<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\TrackingCommandResource;
use App\Models\Organization;
use App\Models\TrackingCommand;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PendingTimerCommandsController
{
    use AuthorizesRequests;

    /**
     * Commands the app may have missed while its live connection was down.
     */
    public function __invoke(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);

        $commands = TrackingCommand::query()
            ->where('user_id', $request->user()->id)
            ->claimable()
            ->oldest('id')
            ->get(['id', 'action', 'task_id', 'status', 'expires_at']);

        return response()->json(['commands' => TrackingCommandResource::collection($commands)]);
    }
}
