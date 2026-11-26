<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Actions\TargetHours\ResolveDailyGoal;
use App\Http\Resources\Api\DailyGoalResource;
use App\Models\Organization;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TargetHoursDailyGoalController
{
    use AuthorizesRequests;

    public function __invoke(Request $request, Organization $organization, ResolveDailyGoal $resolveDailyGoal): JsonResponse
    {
        $this->authorize('view', $organization);

        return response()->json([
            'dailyGoal' => new DailyGoalResource($resolveDailyGoal->handle($request->user(), $organization)),
        ])->header('Cache-Control', 'no-store');
    }
}
