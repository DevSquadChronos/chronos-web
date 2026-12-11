<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Auth\RotateSigningKey;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

class LogoutController
{
    public function __invoke(Request $request, RotateSigningKey $rotateSigningKey): JsonResponse
    {
        /** @var PersonalAccessToken $token */
        $token = $request->user()->currentAccessToken();

        $token->delete();

        $rotateSigningKey->handle($request->user());

        return response()->json([]);
    }
}
