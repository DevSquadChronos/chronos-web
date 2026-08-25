<?php

declare(strict_types = 1);

namespace App\Enums;

enum MonitoringLayer: string
{
    case Organization = 'organization';
    case Role         = 'role';
    case Member       = 'member';
}
