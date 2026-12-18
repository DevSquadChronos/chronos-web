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

readonly class GoogleAuthController
{
    public function __construct(
        private ResolveGoogleUser         $resolveGoogleUser,
        private CompletePendingInvitation $completePendingInvitation,
        private SelfJoinOffer             $selfJoinOffer,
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
        $user   = $this->googleUserFrom($request);

        if (!$user instanceof User) {
            return $this->failed($intent);
        }

        if ($user->hasEnabledTwoFactorAuthentication()) {
            return $this->challengeTwoFactor($user);
        }

        return $this->logIn($request, $user);
    }

    /**
     * Null when the member canceled on Google, when Google or the account lookup failed (reported), or when the
     * Google account cannot sign in here.
     */
    private function googleUserFrom(Request $request): ?User
    {
        if ($request->has('error')) {
            return null;
        }

        try {
            return $this->resolveGoogleUser->handle(Socialite::driver('google')->user());
        } catch (Throwable $exception) {
            report($exception);

            return null;
        }
    }

    /**
     * A completed pending invitation wins over the self-join offer.
     */
    private function logIn(Request $request, User $user): RedirectResponse
    {
        Auth::login($user, remember: true);

        if (!$this->completePendingInvitation->handle($request, $user) && $this->selfJoinOffer->existsFor($user)) {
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
