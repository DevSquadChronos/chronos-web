<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\CompleteTimerCommand;
use App\Http\Requests\Api\CompleteTimerCommandRequest;
use App\Http\Resources\Api\TrackingCommandResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class CompleteTimerCommandController
{
    public function __invoke(CompleteTimerCommandRequest $request, Organization $organization, CompleteTimerCommand $completeTimerCommand): JsonResponse
    {
        $command = $request->command();

        if (!$completeTimerCommand->handle($command, $request->outcome(), $request->tokenId())) {
            return response()->json(['message' => 'This command is not claimed by this session or was already reported.'], Response::HTTP_CONFLICT);
        }

        return response()->json(['command' => TrackingCommandResource::make($command)]);
    }
}
