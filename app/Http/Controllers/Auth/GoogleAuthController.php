<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Auth;

use App\Actions\Invitations\CompletePendingInvitation;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Throwable;

class GoogleAuthController
{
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
            $user = $this->findOrCreateUser($googleUser);
        } catch (Throwable $e) {
            report($e);

            return $this->failed($intent);
        }

        if (!$user instanceof User) {
            return $this->failed($intent);
        }

        Auth::login($user, remember: true);

        app(CompletePendingInvitation::class)->handle($request, $user);

        return redirect()->intended(route('home', absolute: false));
    }

    private function findOrCreateUser(SocialiteUser $googleUser): ?User
    {
        if (!$this->isEmailVerified($googleUser)) {
            return null;
        }

        $user = User::query()->where('google_id', $googleUser->getId())->first();

        if ($user instanceof User) {
            $user->avatar = $googleUser->getAvatar();
            $user->save();

            return $user;
        }

        $user = User::query()->where('email', $googleUser->getEmail())->first();

        if ($user instanceof User) {
            if ($user->google_id !== null && $user->google_id !== $googleUser->getId()) {
                return null;
            }

            $user->google_id = $googleUser->getId();
            $user->avatar    = $googleUser->getAvatar();
            $user->email_verified_at ??= Carbon::now();
            $user->save();

            return $user;
        }

        $user = User::create([
            'name'      => $googleUser->getName(),
            'email'     => $googleUser->getEmail(),
            'google_id' => $googleUser->getId(),
            'avatar'    => $googleUser->getAvatar(),
        ]);

        $user->email_verified_at = Carbon::now();
        $user->save();

        return $user;
    }

    /**
     * Determine whether Google reports the account's e-mail address as verified.
     *
     * Socialite's Google provider does not expose this as a first-class method;
     * it is only available in the raw payload, and Google's API has used both
     * `email_verified` and `verified_email` as the key name across versions.
     */
    private function isEmailVerified(SocialiteUser $googleUser): bool
    {
        $raw = property_exists($googleUser, 'user') ? (array) ($googleUser->user ?? []) : [];

        return ($raw['email_verified'] ?? $raw['verified_email'] ?? false) === true;
    }

    private function failed(string $intent): RedirectResponse
    {
        return redirect()->route($intent)->with(
            'status',
            "We couldn't complete Google sign-in. Please try again.",
        );
    }
}
