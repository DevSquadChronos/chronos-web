<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Api\TaskTimeboxRequest;
use App\Models\Organization;
use Illuminate\Http\Response;

class DestroyTimeboxController
{
    public function __invoke(TaskTimeboxRequest $request, Organization $organization): Response
    {
        $request->timebox()->delete();

        return response()->noContent();
    }
}
