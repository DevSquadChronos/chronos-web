<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Auth;

use App\Actions\Auth\ResolveGoogleUser;
use App\Actions\Invitations\CompletePendingInvitation;
use App\Models\User;
use App\Support\SelfJoinOffer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Throwable;

class GoogleAuthController
{
    public function __construct(
        private readonly ResolveGoogleUser $resolveGoogleUser,
        private readonly CompletePendingInvitation $completePendingInvitation,
        private readonly SelfJoinOffer $selfJoinOffer,
    ) {}

    public function redirect(Request $request): RedirectResponse
    {
        $intent = $request->query('intent') === 'register' ? 'register' : 'login';

        session(['google_auth_intent' => $intent]);

        /** @var AbstractProvider $provider */
        $provider = Socialite::driver('google');

        return $provider->scopes(['openid', 'email', 'profile'])->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $intent = (string) session()->pull('google_auth_intent', 'login');

        if ($request->has('error')) {
            return $this->failed($intent);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable $e) {
            report($e);

            return $this->failed($intent);
        }

        try {
            $user = $this->resolveGoogleUser->handle($googleUser);
        } catch (Throwable $e) {
            report($e);

            return $this->failed($intent);
        }

        if (!$user instanceof User) {
            return $this->failed($intent);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $this->challengeTwoFactor($user);
        }

        Auth::login($user, remember: true);

        if ($this->completePendingInvitation->handle($request, $user)) {
            return redirect()->intended(route('home', absolute: false));
        }

        if ($this->selfJoinOffer->existsFor($user)) {
            return redirect()->route('join.create');
        }

        return redirect()->intended(route('home', absolute: false));
    }

    private function challengeTwoFactor(User $user): RedirectResponse
    {
        if ($this->selfJoinOffer->existsFor($user)) {
            session(['url.intended' => route('join.create')]);
        }

        session(['login.id' => $user->getKey(), 'login.remember' => true]);

        return redirect()->route('two-factor.login');
    }

    private function failed(string $intent): RedirectResponse
    {
        return redirect()->route($intent)->with(
            'status',
            __("We couldn't complete Google sign-in. Please try again."),
        );
    }
}
