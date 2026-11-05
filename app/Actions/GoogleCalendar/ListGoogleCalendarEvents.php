<?php

declare(strict_types = 1);

namespace App\Actions\GoogleCalendar;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendar\Data\GoogleCalendarEvent;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use App\Services\GoogleCalendar\GoogleCalendarService;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Log;

class ListGoogleCalendarEvents
{
    private const int REFRESH_BEFORE_EXPIRY_SECONDS = 60;

    public function __construct(private readonly GoogleCalendarService $googleCalendar) {}

    /**
     * @return list<GoogleCalendarEvent>
     *
     * @throws GoogleCalendarConnectionFailed
     */
    public function handle(GoogleCalendarConnection $connection, CarbonInterface $from, CarbonInterface $to): array
    {
        try {
            return $this->googleCalendar->listEvents($this->freshAccessToken($connection), $from, $to);
        } catch (GoogleCalendarConnectionFailed $exception) {
            if ($exception->isAccessRevoked()) {
                $connection->delete();

                Log::warning('Google Calendar access revoked', ['user_id' => $connection->user_id]);
            }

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
