<?php

declare(strict_types = 1);

namespace App\Actions\GoogleCalendar;

use App\Models\GoogleCalendarConnection;
use App\Models\User;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use Illuminate\Database\UniqueConstraintViolationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Throwable;

class ConnectGoogleCalendar
{
    public const string CALENDAR_SCOPE = 'https://www.googleapis.com/auth/calendar.events.readonly';

    /** @throws GoogleCalendarConnectionFailed */
    public function handle(User $user): GoogleCalendarConnection
    {
        $googleUser = $this->exchangeCode();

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

    /** @throws GoogleCalendarConnectionFailed */
    private function exchangeCode(): SocialiteUser
    {
        try {
            /** @var AbstractProvider $provider */
            $provider   = Socialite::driver('google');
            $googleUser = $provider->redirectUrl((string) config('services.google.calendar_redirect'))->user();
        } catch (Throwable $exception) {
            report($exception);

            throw GoogleCalendarConnectionFailed::authorizationFailed();
        }

        if (!$googleUser instanceof SocialiteUser) {
            throw GoogleCalendarConnectionFailed::authorizationFailed();
        }

        return $googleUser;
    }

    /** @phpstan-assert-if-true non-empty-string $value */
    private function filled(mixed $value): bool
    {
        return is_string($value) && $value !== '';
    }
}
