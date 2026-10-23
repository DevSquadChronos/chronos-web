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
}
