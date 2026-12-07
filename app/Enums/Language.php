<?php

declare(strict_types = 1);

namespace App\Enums;

enum Language: string
{
    case En = 'en';
    case Pt = 'pt';
    case Es = 'es';

    public static function default(): self
    {
        return self::En;
    }

    public function label(): string
    {
        return match ($this) {
            self::En => 'English',
            self::Pt => 'Português',
            self::Es => 'Español',
        };
    }
}
