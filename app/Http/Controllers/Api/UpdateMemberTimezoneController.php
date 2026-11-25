<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\UpdateMemberTimezoneRequest;
use App\Http\Resources\Api\MemberTimezoneResource;
use App\Models\Organization;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;

class UpdateMemberTimezoneController
{
    use AuthorizesRequests;

    /**
     * The timezone belongs to the member, not the organization: the same choice
     * applies in every organization they belong to.
     */
    public function __invoke(UpdateMemberTimezoneRequest $request, Organization $organization): JsonResponse
    {
        $this->authorize('view', $organization);

        $member = $request->user();

        $member->update(['timezone' => $request->validated('timezone')]);

        return response()->json(new MemberTimezoneResource($member));
    }
}
