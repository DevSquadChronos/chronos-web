<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\SuspiciousActivityPattern;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\SuspiciousActivityEventFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * One de-duplicated incident: repeated triggers of the same pattern by the same person inside the de-duplication
 * window are merged into a single event.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property SuspiciousActivityPattern $pattern
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $last_occurred_at
 * @property int $occurrences
 * @property CarbonImmutable|null $critical_notified_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'pattern', 'started_at', 'last_occurred_at', 'occurrences'])]
class SuspiciousActivityEvent extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<SuspiciousActivityEventFactory> */
    use HasFactory;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<SuspiciousActivityOccurrence, $this> */
    public function triggers(): HasMany
    {
        return $this->hasMany(SuspiciousActivityOccurrence::class);
    }

    /**
     * The earliest reported trigger, whose details describe the event.
     *
     * @return HasOne<SuspiciousActivityOccurrence, $this>
     */
    public function firstTrigger(): HasOne
    {
        return $this->hasOne(SuspiciousActivityOccurrence::class)->oldestOfMany('occurred_at');
    }

    /**
     * @param Builder<SuspiciousActivityEvent> $query
     * @param array<int, int> $userIds
     */
    #[Scope]
    protected function forPeopleBetween(Builder $query, array $userIds, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->whereIn('user_id', $userIds)
            ->where('started_at', '>=', $from)
            ->where('started_at', '<', $to);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'pattern'              => SuspiciousActivityPattern::class,
            'started_at'           => 'immutable_datetime',
            'last_occurred_at'     => 'immutable_datetime',
            'occurrences'          => 'integer',
            'critical_notified_at' => 'immutable_datetime',
        ];
    }
}
