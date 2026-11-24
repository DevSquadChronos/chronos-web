<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Resources\Api\Auth\PreferencesResource;
use App\Models\MemberPreference;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ShowPreferencesController
{
    public function __invoke(Request $request): JsonResponse
    {
        return response()->json(new PreferencesResource(MemberPreference::query()->firstOrNew(['user_id' => $request->user()->id])));
    }
}
