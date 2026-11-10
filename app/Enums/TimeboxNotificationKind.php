<?php

declare(strict_types = 1);

namespace App\Enums;

enum TimeboxNotificationKind: string
{
    case Warning = 'warning';
    case Limit   = 'limit';

    /**
     * The timeboxes column holding the member's day this notification was sent.
     */
    public function sentColumn(): string
    {
        return match ($this) {
            self::Warning => 'warning_sent_on',
            self::Limit   => 'limit_sent_on',
        };
    }
}
