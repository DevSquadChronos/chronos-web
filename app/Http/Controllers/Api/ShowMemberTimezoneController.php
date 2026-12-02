<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\MemberTimezoneResource;
use App\Models\Organization;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShowMemberTimezoneController
{
    use AuthorizesRequests;

    public function __invoke(Request $request, Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);

        return response()->json(new MemberTimezoneResource($request->user()));
    }
}
