<?php

declare(strict_types = 1);

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Socialite\Contracts\User as SocialiteUser;

class ResolveGoogleUser
{
    public function handle(SocialiteUser $googleUser, bool $createIfMissing): ?User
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

        if (!$createIfMissing) {
            return null;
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

    private function isEmailVerified(SocialiteUser $googleUser): bool
    {
        $raw = property_exists($googleUser, 'user') ? (array) ($googleUser->user ?? []) : [];

        return ($raw['email_verified'] ?? $raw['verified_email'] ?? false) === true;
    }
}
