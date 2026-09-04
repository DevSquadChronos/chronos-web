<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\Tracking\UpsertTrackingSession;
use App\Http\Requests\Api\UpsertTrackingSessionRequest;
use App\Http\Resources\Api\TrackingSessionResource;
use App\Models\Organization;
use App\Models\TrackingSession;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class UpsertTrackingSessionController
{
    public function __invoke(
        UpsertTrackingSessionRequest $request,
        Organization $organization,
        UpsertTrackingSession $upsertTrackingSession,
    ): JsonResponse {
        $member = $request->user();

        [$session, $existed] = $organization->run(function () use ($request, $member, $upsertTrackingSession): array {
            $existing = TrackingSession::query()
                ->forClientSession($request->string('client_session_id')->value())
                ->first();

            if ($existing instanceof TrackingSession) {
                abort_unless($existing->user_id === $member->id, 404);
                abort_if($existing->isStopped(), Response::HTTP_CONFLICT, 'This tracking session has already been stopped.');
            }

            $session = $upsertTrackingSession->handle($member, [
                'client_session_id' => $request->string('client_session_id')->value(),
                'task_id'           => $request->integer('task_id'),
                'started_at'        => $request->sessionStartedAt(),
                'ended_at'          => $request->sessionEndedAt(),
                'status'            => $request->status(),
                'periods'           => $request->periods(),
            ]);

            return [
                new TrackingSessionResource($session)->resolve($request),
                $existing instanceof TrackingSession,
            ];
        });

        return response()->json(
            ['session' => $session],
            $existed ? Response::HTTP_OK : Response::HTTP_CREATED,
        );
    }
}
