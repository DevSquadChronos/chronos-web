<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\StoreSuspiciousActivityEventRequest;
use App\Jobs\RecordSuspiciousActivity;
use App\Models\Organization;
use Symfony\Component\HttpFoundation\Response;

class StoreSuspiciousActivityEventController
{
    public function __invoke(StoreSuspiciousActivityEventRequest $request, Organization $organization): Response
    {
        RecordSuspiciousActivity::dispatch(
            $request->user()->id,
            $request->pattern(),
            $request->clientEventId(),
            $request->occurredAt(),
            $request->details(),
            computerName: $request->computerName(),
        );

        return response()->noContent(Response::HTTP_ACCEPTED);
    }
}
