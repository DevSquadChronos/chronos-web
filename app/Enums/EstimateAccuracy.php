<?php

declare(strict_types = 1);

namespace App\Enums;

enum EstimateAccuracy: string
{
    case OnPlan = 'on_plan';
    case Over   = 'over';
    case Under  = 'under';
}
