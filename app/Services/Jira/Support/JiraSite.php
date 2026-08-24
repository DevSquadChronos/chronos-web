<?php

declare(strict_types = 1);

namespace App\Services\Jira\Support;

use Illuminate\Support\Str;

class JiraSite
{
    private const string SCHEME = 'https';

    public static function url(string $site): string
    {
        return self::SCHEME . '://' . self::host($site);
    }

    public static function host(string $site): string
    {
        return Str::of($site)
            ->trim()
            ->replaceMatches('#^https?://#i', '')
            ->rtrim('/')
            ->lower()
            ->toString();
    }
}
