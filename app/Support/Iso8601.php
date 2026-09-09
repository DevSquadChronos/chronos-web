<?php

declare(strict_types = 1);

namespace App\Support;

class Iso8601
{
    /** @var array<int, string> */
    public const array INSTANT_FORMATS = [
        'Y-m-d\TH:i:sP',
        'Y-m-d\TH:i:s.vP',
        'Y-m-d\TH:i:s\Z',
        'Y-m-d\TH:i:s.v\Z',
    ];

    public static function instantRule(): string
    {
        return 'date_format:' . implode(',', self::INSTANT_FORMATS);
    }
}
