<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\PtoRequestStatus;
use Database\Factories\PtoRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property ?string $batch_id
 * @property Carbon $date
 * @property int $expected_seconds
 * @property bool $part_of_day
 * @property PtoRequestStatus $status
 * @property ?int $decided_by
 * @property ?Carbon $decided_at
 * @property ?string $decision_reason
 * @property ?int $time_entry_id
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 */
#[Fillable([
    'user_id',
    'batch_id',
    'date',
    'expected_seconds',
    'part_of_day',
    'status',
    'decided_by',
    'decided_at',
    'decision_reason',
    'time_entry_id',
])]
class PtoRequest extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<PtoRequestFactory> */
    use HasFactory;

    /** The most days one request may cover. */
    public const int MAX_PERIOD_DAYS = 31;

    /** A full day of time off, the same for every member whatever their weekly hours. */
    public const int DAY_SECONDS = 8 * 3600;

    /** @var array<string, mixed> */
    #[\Override]
    protected $attributes = [
        'status' => 'pending',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'date'             => 'date',
            'expected_seconds' => 'integer',
            'part_of_day'      => 'boolean',
            'status'           => PtoRequestStatus::class,
            'decided_at'       => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<TimeEntry, $this> */
    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class);
    }

    /**
     * Every day submitted together with this one. A request is one period: its days are
     * approved, declined and cancelled as a whole.
     *
     * @return HasMany<PtoRequest, $this>
     */
    public function period(): HasMany
    {
        return $this->hasMany(self::class, 'batch_id', 'batch_id');
    }

    /** @return Collection<int, PtoRequest> the days of this request's period, earliest first */
    public function periodDays(): Collection
    {
        if ($this->batch_id === null) {
            /** @var Collection<int, PtoRequest> $single */
            $single = new Collection([$this]);

            return $single;
        }

        return $this->period->sortBy(fn(self $day): string => $day->date->toDateString())->values();
    }

    /**
     * One day per period, the first met, so a list shows each request once.
     *
     * @param Collection<int, PtoRequest> $days
     *
     * @return Collection<int, PtoRequest>
     */
    public static function onePerPeriod(Collection $days): Collection
    {
        return $days->unique(fn(PtoRequest $day): string => $day->batch_id ?? "single-{$day->id}")->values();
    }

    public function isPending(): bool
    {
        return $this->status === PtoRequestStatus::Pending;
    }

    public function isApproved(): bool
    {
        return $this->status === PtoRequestStatus::Approved;
    }

    public function isDeclined(): bool
    {
        return $this->status === PtoRequestStatus::Declined;
    }

    /** Why a request that is no longer Pending can't be approved, rejected or withdrawn. */
    public function notPendingMessage(): string
    {
        return $this->status === PtoRequestStatus::Cancelled
            ? __('This request was withdrawn.')
            : __('This request has already been decided.');
    }

    /**
     * Requests that still hold their day: Pending or Approved. Declined and Cancelled free it.
     *
     * @param Builder<PtoRequest> $query
     */
    #[Scope]
    protected function live(Builder $query): void
    {
        $query->whereIn('status', [PtoRequestStatus::Pending, PtoRequestStatus::Approved]);
    }

    /**
     * The days of the period the given request belongs to, or just that day when it was never batched.
     *
     * @param Builder<PtoRequest> $query
     */
    #[Scope]
    protected function periodOf(Builder $query, PtoRequest $ptoRequest): void
    {
        $ptoRequest->batch_id === null
            ? $query->whereKey($ptoRequest->id)
            : $query->where('batch_id', $ptoRequest->batch_id);

        $query->orderBy('date');
    }
}
