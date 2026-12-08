<?php

declare(strict_types = 1);

namespace App\Enums;

enum UsbDeviceAction: string
{
    case Connected = 'connected';
    case Removed   = 'removed';

    public function label(): string
    {
        return match ($this) {
            self::Connected => __('Connected'),
            self::Removed   => __('Removed'),
        };
    }
}
