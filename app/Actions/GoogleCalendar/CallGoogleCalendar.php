<?php

declare(strict_types = 1);

namespace App\Actions\GoogleCalendar;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarAccessRevoked;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use App\Services\GoogleCalendar\GoogleCalendarService;
use Closure;
use Illuminate\Support\Facades\Log;

class CallGoogleCalendar
{
    private const int REFRESH_BEFORE_EXPIRY_SECONDS = 60;

    public function __construct(private readonly GoogleCalendarService $googleCalendar) {}

    /**
     * @template TResult
     *
     * @param Closure(GoogleCalendarService, string): TResult $call
     * @return TResult
     *
     * @throws GoogleCalendarConnectionFailed
     */
    public function handle(GoogleCalendarConnection $connection, Closure $call): mixed
    {
        try {
            return $call($this->googleCalendar, $this->freshAccessToken($connection));
        } catch (GoogleCalendarAccessRevoked $exception) {
            $connection->delete();

            Log::warning('Google Calendar access revoked', ['user_id' => $connection->user_id]);

            throw $exception;
        }
    }

    /** @throws GoogleCalendarConnectionFailed */
    private function freshAccessToken(GoogleCalendarConnection $connection): string
    {
        if ($connection->token_expires_at->isAfter(now()->addSeconds(self::REFRESH_BEFORE_EXPIRY_SECONDS))) {
            return $connection->access_token;
        }

        $tokens = $this->googleCalendar->refreshTokens($connection->refresh_token);

        $connection->update([
            'access_token'     => $tokens->accessToken,
            'token_expires_at' => $tokens->expiresAt,
        ]);

        return $tokens->accessToken;
    }
}
