<?php

declare(strict_types = 1);

namespace App\Actions\GoogleCalendar;

use App\Models\GoogleCalendarConnection;
use App\Services\GoogleCalendar\Exceptions\GoogleCalendarConnectionFailed;
use App\Services\GoogleCalendar\GoogleCalendarService;

class DisconnectGoogleCalendar
{
    public function __construct(private readonly GoogleCalendarService $googleCalendar) {}

    public function handle(GoogleCalendarConnection $connection): void
    {
        try {
            $this->googleCalendar->revoke($connection->refresh_token);
        } catch (GoogleCalendarConnectionFailed) {
        }

        $connection->delete();
    }
}
