<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Auth\IssueSigningKey;
use App\Http\Resources\Api\Auth\SigningKeyResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SigningKeyController
{
    public function __invoke(Request $request, IssueSigningKey $issueSigningKey): JsonResponse
    {
        $signingKey = $issueSigningKey->handle($request->user());

        return response()
            ->json(new SigningKeyResource($signingKey))
            ->header('Cache-Control', 'no-store');
    }
}
