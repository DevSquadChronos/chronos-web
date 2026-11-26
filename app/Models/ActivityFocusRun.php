<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\ActivityFocusRunFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property Carbon $started_at
 * @property int $seconds
 */
#[Fillable(['user_id', 'started_at', 'seconds'])]
class ActivityFocusRun extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ActivityFocusRunFactory> */
    use HasFactory;

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['started_at' => 'datetime'];
    }
}
