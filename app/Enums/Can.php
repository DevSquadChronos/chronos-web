<?php

declare(strict_types = 1);

namespace App\Enums;

enum Can: string
{
    case AccessAdmin                = 'access admin';
    case Impersonate                = 'can impersonate';
    case ManageOrganizationCreation = 'manage organization creation';
}
