<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Requests\Api\Auth\DesktopTokenRequest;
use Illuminate\Http\JsonResponse;

class DesktopTokenController
{
    public function __invoke(DesktopTokenRequest $request): JsonResponse
    {
        //
    }
}
