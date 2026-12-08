<?php

declare(strict_types = 1);

namespace App\Enums;

enum MemberDetailTab: string
{
    case RolesPermissions = 'roles-permissions';
    case UsbDevices       = 'usb-devices';
    case GitRemotes       = 'git-remotes';
}
