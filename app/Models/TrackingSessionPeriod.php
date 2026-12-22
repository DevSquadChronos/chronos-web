<?php

declare(strict_types = 1);

namespace App\Models;

use App\Observers\TrackingSessionPeriodObserver;
use Carbon\CarbonImmutable;
use Database\Factories\TrackingSessionPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Override;
use Stancl\Tenancy\Database\Concerns\BelongsToPrimaryModel;

/**
 * @property int $id
 * @property int $tracking_session_id
 * @property ?int $time_entry_id
 * @property CarbonImmutable $started_at
 * @property ?CarbonImmutable $ended_at
 * @property ?Carbon $created_at
 */
#[Fillable(['tracking_session_id', 'time_entry_id', 'started_at', 'ended_at'])]
#[ObservedBy(TrackingSessionPeriodObserver::class)]
class TrackingSessionPeriod extends Model
{
    use BelongsToPrimaryModel;
    /** @use HasFactory<TrackingSessionPeriodFactory> */
    use HasFactory;

    #[Override]
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @return BelongsTo<TrackingSession, $this> */
    public function trackingSession(): BelongsTo
    {
        return $this->belongsTo(TrackingSession::class);
    }

    /** @return BelongsTo<TimeEntry, $this> */
    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class);
    }

    /** @return HasMany<Screenshot, $this> */
    public function screenshots(): HasMany
    {
        return $this->hasMany(Screenshot::class);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'ended_at'   => 'datetime',
        ];
    }

    public function getRelationshipToPrimaryModel(): string
    {
        return 'trackingSession';
    }
}
