<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Alerts\SummarizeAlert;
use App\Http\Requests\Alerts\SummaryRequest;
use App\Models\Alert;
use Illuminate\Http\JsonResponse;

class AlertSummaryController
{
    /**
     * Describes the alert sheet's unsaved draft with the labels and reach the alerts list would show.
     */
    public function __invoke(SummaryRequest $request, SummarizeAlert $summarizeAlert): JsonResponse
    {
        return response()->json($summarizeAlert->handle(new Alert($request->validated())));
    }
}
