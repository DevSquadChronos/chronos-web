<?php

declare(strict_types = 1);

namespace App\Enums;

enum UsageClassification: string
{
    case Productive   = 'productive';
    case Unproductive = 'unproductive';
    case Neutral      = 'neutral';
}
