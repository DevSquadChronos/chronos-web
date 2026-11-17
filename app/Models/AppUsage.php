<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\UsageKind;
use Database\Factories\AppUsageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $tracking_session_id
 * @property UsageKind $kind
 * @property string $identifier
 * @property int $seconds
 * @property Carbon $captured_at
 */
#[Fillable([
    'tracking_session_id',
    'kind',
    'identifier',
    'seconds',
    'captured_at',
])]
class AppUsage extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<AppUsageFactory> */
    use HasFactory;

    /** @return BelongsTo<TrackingSession, $this> */
    public function trackingSession(): BelongsTo
    {
        return $this->belongsTo(TrackingSession::class);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'kind'        => UsageKind::class,
            'captured_at' => 'datetime',
        ];
    }
}
