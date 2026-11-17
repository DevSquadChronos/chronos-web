<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Preferences\UpdateMemberPreferences;
use App\Http\Requests\Api\Auth\UpdatePreferencesRequest;
use App\Http\Resources\Api\Auth\PreferencesResource;
use Illuminate\Http\JsonResponse;

class UpdatePreferencesController
{
    public function __invoke(UpdatePreferencesRequest $request, UpdateMemberPreferences $updateMemberPreferences): JsonResponse
    {
        $preference = $updateMemberPreferences->handle($request->user(), $request->validated());

        return response()->json(new PreferencesResource($preference));
    }
}
