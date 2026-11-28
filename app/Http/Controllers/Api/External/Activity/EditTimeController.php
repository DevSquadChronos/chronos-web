<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\External\Activity;

use App\Actions\ExternalApi\AddManualTimeEntry;
use App\Http\Middleware\AuthenticateExternalApiKey;
use App\Http\Requests\Api\External\Activity\EditTimeRequest;
use App\Http\Resources\Api\External\TimeEntryResource;
use App\Models\OrganizationApiKey;
use App\Models\TimeEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Response;

class EditTimeController
{
    public function __invoke(EditTimeRequest $request, AddManualTimeEntry $addManualTimeEntry): JsonResponse
    {
        /** @var OrganizationApiKey $connection */
        $connection = $request->attributes->get(AuthenticateExternalApiKey::CONNECTION_ATTRIBUTE);

        $entry = $addManualTimeEntry->handle(
            $connection,
            $request->member(),
            $request->start(),
            $request->end(),
            $request->projectId(),
            $request->taskId(),
            $request->reason(),
        );

        return new TimeEntryResource(
            TimeEntry::query()->withLatestAdjustment()->with(['project:id,name', 'task:id,title'])->findOrFail($entry->id),
        )->response()->setStatusCode(Response::HTTP_CREATED);
    }
}
