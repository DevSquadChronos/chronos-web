<?php

declare(strict_types = 1);

namespace App\Services\GoogleCalendar\Exceptions;

use Exception;

class GoogleCalendarConnectionFailed extends Exception
{
    private const int ACCESS_REVOKED = 1;

    public static function authorizationFailed(): self
    {
        return new self('Google Calendar was not connected. Please try again.');
    }

    public static function calendarAccessNotGranted(): self
    {
        return new self('Chronos needs access to your calendar. Connect again and allow calendar access.');
    }

    public static function accessRevoked(): self
    {
        return new self('Chronos lost access to Google Calendar. Connect again.', self::ACCESS_REVOKED);
    }

    public static function unreachable(): self
    {
        return new self("We couldn't reach Google Calendar. Try again in a few minutes.");
    }

    public function isAccessRevoked(): bool
    {
        return $this->getCode() === self::ACCESS_REVOKED;
    }
}
