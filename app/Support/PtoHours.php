<?php

declare(strict_types = 1);

namespace App\Support;

/** Hours as members read them in messages: 6h, 16h, 7.5h. */
final class PtoHours
{
    public static function format(int $seconds): string
    {
        return round($seconds / 3600, 2) . 'h';
    }
}
