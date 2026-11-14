<?php

declare(strict_types = 1);

namespace App\Enums;

enum HoursByProjectGroup: string
{
    case Project = 'project';
    case Person  = 'person';

    public static function default(): self
    {
        return self::Project;
    }
}
