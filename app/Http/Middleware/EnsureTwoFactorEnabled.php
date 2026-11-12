<?php

declare(strict_types = 1);

namespace App\Http\Middleware;

use App\Models\Organization;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureTwoFactorEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Organization $organization */
        $organization = tenant();

        /** @var User $user */
        $user = $request->user();

        if (!$this->mustSetUpTwoFactor($request, $organization, $user)) {
            return $next($request);
        }

        if ($request->expectsJson() && !$request->header('X-Inertia')) {
            return response()->json(['message' => __('Two-factor authentication is required by this organization.')], 403);
        }

        return redirect()->route('security.edit');
    }

    private function mustSetUpTwoFactor(Request $request, Organization $organization, User $user): bool
    {
        if (!$organization->requiresTwoFactor() || $user->hasEnabledTwoFactorAuthentication()) {
            return false;
        }

        if ($request->session()->has('impersonate')) {
            return false;
        }

        $sessionStartedAt = $request->session()->get('authenticated_at');

        return !is_int($sessionStartedAt)
            || $sessionStartedAt >= $organization->two_factor_required_at->getTimestamp();
    }
}
