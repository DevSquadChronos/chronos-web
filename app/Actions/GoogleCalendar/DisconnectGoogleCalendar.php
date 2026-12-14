<?php

declare(strict_types = 1);

namespace App\Actions\GoogleCalendar;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use App\Services\GoogleCalendar\GoogleCalendarService;

readonly class DisconnectGoogleCalendar
{
    public function __construct(private GoogleCalendarService $googleCalendar) {}

    public function handle(GoogleCalendarConnection $connection): void
    {
        try {
            $this->googleCalendar->revoke($connection->refresh_token);
        } catch (GoogleCalendarConnectionFailed) {
            // A token Google already revoked or expired must not block removing the local connection.
        }

        $connection->delete();
    }
}
