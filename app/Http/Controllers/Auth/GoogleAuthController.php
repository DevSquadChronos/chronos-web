<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Auth;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

class GoogleAuthController
{
    public function redirect(Request $request): RedirectResponse
    {
        $intent = $request->query('intent') === 'register' ? 'register' : 'login';

        session(['google_auth_intent' => $intent]);

        return Socialite::driver('google')
            ->scopes(['openid', 'email', 'profile'])
            ->redirect();
    }

    public function callback(Request $request): RedirectResponse
    {
        $intent = (string) session()->pull('google_auth_intent', 'login');

        if ($request->has('error')) {
            return $this->failed($intent);
        }

        try {
            $googleUser = Socialite::driver('google')->user();
        } catch (Throwable) {
            return $this->failed($intent);
        }

        Auth::login($this->findOrCreateUser($googleUser), remember: true);

        return redirect()->intended(route('dashboard', absolute: false));
    }

    private function findOrCreateUser(SocialiteUser $googleUser): User
    {
        $user = User::query()->where('google_id', $googleUser->getId())->first();

        if ($user instanceof User) {
            return $user;
        }

        $user = User::query()->where('email', $googleUser->getEmail())->first();

        if ($user instanceof User) {
            $user->google_id = $googleUser->getId();
            $user->email_verified_at ??= now();
            $user->save();

            return $user;
        }

        $user = User::create([
            'name'      => $googleUser->getName(),
            'email'     => $googleUser->getEmail(),
            'google_id' => $googleUser->getId(),
        ]);

        $user->email_verified_at = now();
        $user->save();

        return $user;
    }

    private function failed(string $intent): RedirectResponse
    {
        return redirect()->route($intent)->with(
            'status',
            "We couldn't complete Google sign-in. Please try again.",
        );
    }
}
