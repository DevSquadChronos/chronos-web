<?php

declare(strict_types = 1);

namespace App\Enums;

enum QueueConnection: string
{
    case LongTimeout = 'redis-long-timeout';
}
