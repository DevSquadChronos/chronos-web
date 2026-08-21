<?php

declare(strict_types = 1);

namespace App\Models;

use App\Models\Traits\UsesCentralConnection;
use Database\Factories\PermissionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Permission extends Model
{
    /** @use HasFactory<PermissionFactory> */
    use HasFactory;
    use UsesCentralConnection;
}
