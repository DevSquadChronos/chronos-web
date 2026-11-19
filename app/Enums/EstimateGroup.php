<?php

declare(strict_types = 1);

namespace App\Enums;

enum EstimateGroup: string
{
    case Sprint = 'sprint';
    case Epic   = 'epic';
    case Task   = 'task';

    public static function default(): self
    {
        return self::Sprint;
    }
}
