<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Api\Auth;

use App\Http\Requests\Api\Auth\DesktopTokenRequest;
use App\Http\Resources\Api\Auth\MemberResource;
use App\Models\User;
use App\Support\DesktopAuthorizationCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

class DesktopTokenController
{
    public function __invoke(DesktopTokenRequest $request): JsonResponse
    {
        /** @var array{user_id: int, code_challenge: string, redirect_uri: string}|null $entry */
        $entry = Cache::pull(
            DesktopAuthorizationCode::cacheKey($request->string('code')->toString()),
        );

        if (is_null($entry)) {
            return response()->json(['error' => 'invalid_or_expired_code'], Response::HTTP_BAD_REQUEST);
        }

        return $this->issueToken($entry, $request->string('code_verifier')->toString());
    }

    /**
     * @param array{user_id: int, code_challenge: string, redirect_uri: string} $entry
     */
    private function issueToken(array $entry, string $codeVerifier): JsonResponse
    {
        $challenge = DesktopAuthorizationCode::challengeFor($codeVerifier);

        if (!hash_equals($entry['code_challenge'], $challenge)) {
            return response()->json(['error' => 'invalid_code_verifier'], Response::HTTP_BAD_REQUEST);
        }

        $user = User::query()->find($entry['user_id']);

        if (!$user instanceof User) {
            return response()->json(['error' => 'invalid_or_expired_code'], Response::HTTP_BAD_REQUEST);
        }

        return response()->json([
            'token'  => $user->createToken('chronos-app')->plainTextToken,
            'member' => new MemberResource($user),
        ]);
    }
}
