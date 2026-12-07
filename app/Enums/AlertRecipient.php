<?php

declare(strict_types = 1);

namespace App\Enums;

/**
 * Case order is the order recipients are listed in.
 */
enum AlertRecipient: string
{
    case Member  = 'member';
    case Manager = 'manager';
    case Admin   = 'admin';

    public function shortLabel(): string
    {
        return match ($this) {
            self::Member  => __('Member'),
            self::Manager => __('Manager'),
            self::Admin   => __('Admins'),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Member  => __('The person tracking'),
            self::Manager => __('Project manager'),
            self::Admin   => __('Admins'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Member  => __('Gets the notification on their desktop.'),
            self::Manager => __('Gets a copy for the people on their projects.'),
            self::Admin   => __('Everyone with the Admin role gets a copy.'),
        };
    }
}
