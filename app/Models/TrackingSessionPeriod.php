<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\TrackingSessionPeriodFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $tracking_session_id
 * @property Carbon $started_at
 * @property ?Carbon $ended_at
 * @property ?Carbon $created_at
 */
#[Fillable(['tracking_session_id', 'started_at', 'ended_at'])]
class TrackingSessionPeriod extends Model
{
    /** @use HasFactory<TrackingSessionPeriodFactory> */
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
            'started_at' => 'datetime',
            'ended_at'   => 'datetime',
        ];
    }
}
