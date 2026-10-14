<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\StoreGitRemoteEventRequest;
use App\Http\Resources\Api\GitRemoteEventResource;
use App\Models\GitRemoteEvent;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class StoreGitRemoteEventController
{
    public function __invoke(StoreGitRemoteEventRequest $request, Organization $organization): JsonResponse
    {
        $event = GitRemoteEvent::query()->createOrFirst(
            ['user_id' => $request->user()->id, 'client_event_id' => $request->clientEventId()],
            [...$request->eventAttributes(), 'occurred_at' => $request->occurredAt()],
        );

        return response()->json(
            ['event' => new GitRemoteEventResource($event)->resolve($request)],
            $event->wasRecentlyCreated ? Response::HTTP_CREATED : Response::HTTP_OK,
        );
    }
}
