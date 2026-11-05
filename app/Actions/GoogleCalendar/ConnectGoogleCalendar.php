<?php

declare(strict_types = 1);

namespace App\Actions\GoogleCalendar;

use App\Models\GoogleCalendarConnection;
use App\Models\User;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use Illuminate\Database\UniqueConstraintViolationException;
use Laravel\Socialite\Two\User as SocialiteUser;

class ConnectGoogleCalendar
{
    public const string CALENDAR_SCOPE = 'https://www.googleapis.com/auth/calendar.events.readonly';

    /** @throws GoogleCalendarConnectionFailed */
    public function handle(User $user, SocialiteUser $googleUser): GoogleCalendarConnection
    {
        if (!in_array(self::CALENDAR_SCOPE, (array) $googleUser->approvedScopes, true)) {
            throw GoogleCalendarConnectionFailed::calendarAccessNotGranted();
        }

        $email = $googleUser->getEmail();

        if (!$this->filled($googleUser->refreshToken) || !$this->filled($googleUser->token) || !$this->filled($email)) {
            throw GoogleCalendarConnectionFailed::authorizationFailed();
        }

        $attributes = [
            'google_email'     => $email,
            'access_token'     => $googleUser->token,
            'refresh_token'    => $googleUser->refreshToken,
            'token_expires_at' => now()->addSeconds((int) $googleUser->expiresIn),
        ];

        try {
            return $user->googleCalendarConnection()->updateOrCreate([], $attributes);
        } catch (UniqueConstraintViolationException) {
            return $user->googleCalendarConnection()->updateOrCreate([], $attributes);
        }
    }

    /** @phpstan-assert-if-true non-empty-string $value */
    private function filled(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }
}
