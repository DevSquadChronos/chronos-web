<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Resources\Api\Auth\MemberResource;
use App\Models\MemberPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json([
            'member'      => new MemberResource($request->user()),
            'preferences' => MemberPreference::forMember($request->user())->toPreferencesArray(),
        ]);
    }
}
