<?php

declare(strict_types = 1);

namespace App\Enums;

enum Can: string
{
    case AccessAdmin                = 'access admin';
    case ManageOrganizationCreation = 'manage organization creation';
}
