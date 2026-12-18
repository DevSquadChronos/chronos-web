<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Auth;

use App\Http\Requests\Auth\DesktopAuthorizeRequest;
use App\Models\User;
use App\Support\DesktopAuthorizationCode;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Symfony\Component\HttpFoundation\Response;

class DesktopAuthorizeController
{
    public function __invoke(DesktopAuthorizeRequest $request): InertiaResponse | Response
    {
        /** @var User $user */
        $user = $request->user();

        $requiredByOrganization = $user->activeOrganizations()
            ->whereNotNull('organizations.two_factor_required_at')
            ->exists();

        if ($requiredByOrganization && !$user->hasEnabledTwoFactorAuthentication()) {
            return $this->twoFactorRequired($request);
        }

        $code = Str::random(64);

        $redirectUri = $request->string('redirect_uri')->toString();

        Cache::put(
            DesktopAuthorizationCode::cacheKey($code),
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
     * No code is issued. The page offers the member the two-factor settings, or a
     * callback without a code, which the desktop app treats as a cancelled sign-in.
     */
    private function twoFactorRequired(DesktopAuthorizeRequest $request): Response
    {
        return Inertia::render('auth/desktop-authorized', [
            'email'       => null,
            'callbackUrl' => null,
            'error'       => 'two_factor_required',
            'settingsUrl' => route('security.edit'),
            'cancelUrl'   => $request->string('redirect_uri')->toString() . '?' . http_build_query([
                'state' => $request->string('state')->toString(),
                'error' => 'two_factor_required',
            ]),
        ])->toResponse($request)->setStatusCode(Response::HTTP_FORBIDDEN);
    }
}
