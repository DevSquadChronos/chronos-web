<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\StoreGitRemoteEventRequest;
use App\Jobs\RecordGitRemoteEvent;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class StoreGitRemoteEventController
{
    public function __invoke(StoreGitRemoteEventRequest $request, Organization $organization): Response
    {
        RecordGitRemoteEvent::dispatch(
            $request->user()->id,
            $request->clientEventId(),
            [...$request->eventAttributes(), 'occurred_at' => $request->occurredAt()],
            $request->computerName(),
        );

        return response()->noContent(Response::HTTP_ACCEPTED);
    }
}
