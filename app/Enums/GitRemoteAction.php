<?php

declare(strict_types = 1);

namespace App\Enums;

enum GitRemoteAction: string
{
    case Added   = 'added';
    case Changed = 'changed';
    case Removed = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Added   => __('Added'),
            self::Changed => __('Changed'),
            self::Removed => __('Removed'),
        };
    }
}
