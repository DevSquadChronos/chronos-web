<?php

declare(strict_types = 1);

namespace App\Services\GoogleCalendar\Exceptions;

use Exception;

class GoogleCalendarConnectionFailed extends Exception
{
    public static function authorizationFailed(): self
    {
        return new self(__('Google Calendar was not connected. Please try again.'));
    }

    public static function calendarAccessNotGranted(): self
    {
        return new self(__('Chronos needs access to your calendar. Connect again and allow calendar access.'));
    }

    public static function accessRevoked(): GoogleCalendarAccessRevoked
    {
        return new GoogleCalendarAccessRevoked(__('Chronos lost access to Google Calendar. Connect again.'));
    }

    public static function unreachable(): self
    {
        return new self(__("We couldn't reach Google Calendar. Try again in a few minutes."));
    }
}
