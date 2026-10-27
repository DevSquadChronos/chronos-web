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
            self::Member  => 'Member',
            self::Manager => 'Manager',
            self::Admin   => 'Admins',
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Member  => 'The person tracking',
            self::Manager => 'Project manager',
            self::Admin   => 'Admins',
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::Member  => 'Gets the notification on their desktop.',
            self::Manager => 'Gets a copy for the people on their projects.',
            self::Admin   => 'Everyone with the Admin role gets a copy.',
        };
    }
}
