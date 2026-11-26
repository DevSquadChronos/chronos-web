<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\ActivitySummaryRefreshFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property ?Carbon $created_at
 */
#[Fillable(['user_id', 'starts_at', 'ends_at'])]
class ActivitySummaryRefresh extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ActivitySummaryRefreshFactory> */
    use HasFactory;

    public const null UPDATED_AT = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at'   => 'datetime',
        ];
    }
}
