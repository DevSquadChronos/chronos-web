<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Requests\Api\Auth\LoginRequest;
use App\Http\Resources\Api\Auth\MemberResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Symfony\Component\HttpFoundation\Response;

class LoginController
{
    public function __invoke(LoginRequest $request): JsonResponse
    {
        $user = User::query()->where('email', $request->string('email')->toString())->first();

        if (!$user instanceof User || $user->password === null || !Hash::check($request->string('password')->toString(), $user->password)) {
            return response()->json(['error' => 'invalid_credentials'], Response::HTTP_UNAUTHORIZED);
        }

        if ($user->email_verified_at === null) {
            return response()->json(['error' => 'email_not_verified'], Response::HTTP_FORBIDDEN);
        }

        $token = $user->createToken('dtt-app')->plainTextToken;

        return response()->json([
            'token'  => $token,
            'member' => new MemberResource($user),
        ]);
    }
}
