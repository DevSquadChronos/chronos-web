<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\DesktopAuthorizeRequest;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;

class DesktopAuthorizeController
{
    public function __invoke(DesktopAuthorizeRequest $request): InertiaResponse
    {
        /** @var User $user */
        $user = $request->user();

        $code = Str::random(64);

        $redirectUri = $request->string('redirect_uri')->toString();

        Cache::put(
            self::cacheKey($code),
            [
                'user_id'        => $user->id,
                'code_challenge' => $request->string('code_challenge')->toString(),
                'redirect_uri'   => $redirectUri,
            ],
            now()->addMinutes(2),
        );

        return Inertia::render('auth/desktop-authorized', [
            'email'       => $user->email,
            'callbackUrl' => $redirectUri . '?' . http_build_query([
                'code'  => $code,
                'state' => $request->string('state')->toString(),
            ]),
            'error' => null,
        ]);
    }

    /**
     * The code itself is never a cache key. The cache store is shared and
     * durable, so only a digest of the code is written; a read of the store
     * alone yields nothing redeemable.
     */
    public static function cacheKey(string $code): string
    {
        return 'desktop-auth-code:' . hash('sha256', $code);
    }
}
