<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\ScreenshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property ?string $client_id
 * @property int $tracking_session_period_id
 * @property int $time_entry_id
 * @property Carbon $captured_at
 * @property int $duration_seconds
 * @property ?int $activity_percent
 * @property ?int $keyboard_activity_percent
 * @property ?int $mouse_activity_percent
 * @property ?string $disk
 * @property ?string $path
 * @property ?int $display_index
 * @property ?Carbon $deleted_at
 */
#[Fillable([
    'client_id',
    'tracking_session_period_id',
    'time_entry_id',
    'captured_at',
    'duration_seconds',
    'activity_percent',
    'keyboard_activity_percent',
    'mouse_activity_percent',
    'disk',
    'path',
    'display_index',
])]
class Screenshot extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ScreenshotFactory> */
    use HasFactory;
    use SoftDeletes;

    /** @return BelongsTo<TrackingSessionPeriod, $this> */
    public function trackingSessionPeriod(): BelongsTo
    {
        return $this->belongsTo(TrackingSessionPeriod::class);
    }

    /** @return BelongsTo<TimeEntry, $this> */
    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class);
    }

    /** @param Builder<Screenshot> $query */
    #[Scope]
    protected function lowActivity(Builder $query, int $threshold = 30): void
    {
        $query->whereRaw('COALESCE(ROUND((keyboard_activity_percent + mouse_activity_percent) / 2), activity_percent) < ?', [$threshold]);
    }

    protected function casts(): array
    {
        return ['captured_at' => 'datetime'];
    }
}
