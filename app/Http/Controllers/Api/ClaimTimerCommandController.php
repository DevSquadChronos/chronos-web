<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\ClaimTimerCommand;
use App\Http\Requests\Api\TimerCommandRequest;
use App\Http\Resources\Api\TrackingCommandResource;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ClaimTimerCommandController
{
    public function __invoke(TimerCommandRequest $request, Organization $organization, ClaimTimerCommand $claimTimerCommand): JsonResponse
    {
        $command = $request->command();

        if (!$claimTimerCommand->handle($command, $request->tokenId())) {
            return response()->json(['message' => 'This command was already handled or expired.'], Response::HTTP_CONFLICT);
        }

        return response()->json(['command' => TrackingCommandResource::make($command)]);
    }
}
