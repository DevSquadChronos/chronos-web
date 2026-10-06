<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Resources\Api\OrganizationSummaryResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrganizationsController
{
    public function __invoke(Request $request): JsonResponse
    {
        $organizations = $request->user()
            ->organizations()
            ->wherePivotNull('deactivated_at')
            ->orderBy('name')
            ->get();

        return response()->json([
            'organizations' => OrganizationSummaryResource::collection($organizations),
        ]);
    }
}
