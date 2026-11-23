<?php

declare(strict_types = 1);

namespace App\Models;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Security\SecurityFiltersDTO;
use App\Enums\SecurityEventSeverity;
use App\Enums\SecurityEventStatus;
use App\Enums\SecurityEventType;
use App\Enums\SuspiciousActivityPattern;
use App\Enums\SuspiciousCommandRule;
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
 * window are merged into a single event. Its review status is never mass assignable: only an admin's status change
 * writes it.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property SuspiciousActivityPattern $pattern
 * @property SecurityEventSeverity $severity
 * @property SuspiciousCommandRule|null $command_rule
 * @property string|null $subject
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $last_occurred_at
 * @property int $occurrences
 * @property SecurityEventStatus $status
 * @property int|null $status_changed_by
 * @property CarbonImmutable|null $status_changed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'pattern', 'severity', 'command_rule', 'subject', 'started_at', 'last_occurred_at', 'occurrences'])]
class SuspiciousActivityEvent extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<SuspiciousActivityEventFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'open',
    ];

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

    /** @return HasOne<SuspiciousActivityOccurrence, $this> */
    public function firstTrigger(): HasOne
    {
        return $this->hasOne(SuspiciousActivityOccurrence::class)->oldestOfMany('occurred_at');
    }

    /** @return BelongsTo<User, $this> */
    public function statusChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by');
    }

    public function title(): string
    {
        return match ($this->pattern) {
            SuspiciousActivityPattern::SuspiciousCommand  => $this->command_rule?->label() ?? 'Suspicious command',
            SuspiciousActivityPattern::ArtificialActivity => $this->pattern->label(),
            SuspiciousActivityPattern::ExternalDevice,
            SuspiciousActivityPattern::GitRemoteChanged => $this->subject === null ? $this->pattern->label() : "{$this->pattern->label()}: {$this->subject}",
        };
    }

    public function securityType(): SecurityEventType
    {
        return $this->pattern->securityType();
    }

    /** @param Builder<SuspiciousActivityEvent> $query */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', SecurityEventStatus::Open);
    }

    /** @param Builder<SuspiciousActivityEvent> $query */
    #[Scope]
    protected function startedWithin(Builder $query, DashboardWindowDTO $window): void
    {
        $query->where('started_at', '>=', $window->from)->where('started_at', '<', $window->to);
    }

    /** @param Builder<SuspiciousActivityEvent> $query */
    #[Scope]
    protected function forSecurityListing(Builder $query, SecurityFiltersDTO $filters): void
    {
        $query->startedWithin($filters->window)
            ->orderByDesc('started_at')
            ->orderByDesc('id');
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
            'pattern'           => SuspiciousActivityPattern::class,
            'severity'          => SecurityEventSeverity::class,
            'command_rule'      => SuspiciousCommandRule::class,
            'status'            => SecurityEventStatus::class,
            'status_changed_at' => 'immutable_datetime',
            'started_at'        => 'immutable_datetime',
            'last_occurred_at'  => 'immutable_datetime',
            'occurrences'       => 'integer',
        ];
    }
}
