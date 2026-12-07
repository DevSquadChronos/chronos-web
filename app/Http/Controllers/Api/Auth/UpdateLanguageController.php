<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Actions\Users\UpdateUserLanguage;
use App\Http\Requests\Api\UpdateLanguageRequest;
use App\Http\Resources\Api\Auth\MemberResource;
use Illuminate\Http\JsonResponse;

class UpdateLanguageController
{
    public function __invoke(UpdateLanguageRequest $request, UpdateUserLanguage $updateUserLanguage): JsonResponse
    {
        $member = $updateUserLanguage->handle($request->user(), $request->language());

        return response()->json([
            'member' => new MemberResource($member),
        ]);
    }
}
