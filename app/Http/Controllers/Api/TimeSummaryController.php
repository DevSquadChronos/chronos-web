<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\TimeSummaryRequest;
use App\Models\Organization;
use App\Models\TimeEntry;
use Illuminate\Http\JsonResponse;

class TimeSummaryController
{
    public function __invoke(TimeSummaryRequest $request, Organization $organization): JsonResponse
    {
        $userId  = $request->user()->id;
        $windows = $request->windows();

        $summary = [];

        foreach ($windows as $window) {
            $summary[$window['key']] = (int) TimeEntry::query()
                ->where('user_id', $userId)
                ->where('started_at', '>=', $window['from'])
                ->where('started_at', '<', $window['to'])
                ->sum('tracked_seconds');
        }

        return response()->json(['summary' => $summary]);
    }
}
