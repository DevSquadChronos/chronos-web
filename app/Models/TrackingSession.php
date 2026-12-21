<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\TrackingSessionsBuilder;
use App\Enums\TrackingSessionStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TrackingSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Override;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property string $client_session_id
 * @property int $user_id
 * @property int $task_id
 * @property CarbonImmutable $started_at
 * @property int $duration_seconds
 * @property int $unsynced_elapsed_ms
 * @property TrackingSessionStatus $status
 * @property ?TrackingSessionPeriod $openPeriod
 * @property ?Carbon $created_at
 */
#[Fillable(['client_session_id', 'user_id', 'task_id', 'started_at', 'duration_seconds', 'unsynced_elapsed_ms', 'status'])]
class TrackingSession extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TrackingSessionFactory> */
    use HasFactory;

    #[Override]
    protected $dateFormat = 'Y-m-d H:i:s.v';

    public function totalTrackedSeconds(): int
    {
        return $this->duration_seconds + intdiv($this->unsynced_elapsed_ms, 1000);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<TrackingSessionPeriod, $this> */
    public function periods(): HasMany
    {
        return $this->hasMany(TrackingSessionPeriod::class);
    }

    /** @return HasMany<Activity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(Activity::class);
    }

    /** @return HasOne<TrackingSessionPeriod, $this> */
    public function openPeriod(): HasOne
    {
        return $this->hasOne(TrackingSessionPeriod::class)
            ->whereNull('ended_at')
            ->latest('started_at');
    }

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): TrackingSessionsBuilder
    {
        return new TrackingSessionsBuilder($query);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'started_at' => 'datetime',
            'status'     => TrackingSessionStatus::class,
        ];
    }
}
