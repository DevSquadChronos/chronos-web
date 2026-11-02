<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Sparta;

use App\Actions\Sparta\AddPto;
use App\Http\Middleware\AuthenticateSpartaApiKey;
use App\Http\Requests\Api\Sparta\AddPtoRequest;
use App\Http\Resources\Api\Sparta\TimeEntryResource;
use App\Models\SpartaConnection;
use App\Models\TimeEntry;
use Illuminate\Http\JsonResponse;

class EditTimeController
{
    public function __invoke(AddPtoRequest $request, AddPto $addPto): JsonResponse
    {
        /** @var SpartaConnection $connection */
        $connection = $request->attributes->get(AuthenticateSpartaApiKey::CONNECTION_ATTRIBUTE);

        $entry = $addPto->handle($connection, $request->member(), $request->start(), $request->end(), $request->reason());

        return new TimeEntryResource(
            TimeEntry::query()->withLatestAdjustment()->with(['project:id,name', 'task:id,title'])->findOrFail($entry->id),
        )->response()->setStatusCode(201);
    }
}
