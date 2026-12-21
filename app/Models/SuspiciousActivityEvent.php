<?php

declare(strict_types = 1);

namespace App\Models;

use App\DTO\Dashboard\DashboardWindowDTO;
use App\DTO\Security\SecurityFiltersDTO;
use App\Enums\SecurityEventSeverity;
use App\Enums\SecurityEventStatus;
use App\Enums\SecurityEventType;
use App\Enums\SecuritySortColumn;
use App\Enums\SortDirection;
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
use Illuminate\Support\Str;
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
 * @property CarbonImmutable|null $critical_notified_at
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

    /** @return BelongsTo<User, $this> */
    public function statusChangedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'status_changed_by');
    }

    public function title(): string
    {
        return match ($this->pattern) {
            SuspiciousActivityPattern::SuspiciousCommand  => $this->command_rule?->label() ?? __('Suspicious command'),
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
            ->when($filters->type, fn(Builder $query, SecurityEventType $type) => $query->whereIn('pattern', $type->patterns()))
            ->when($filters->personId, fn(Builder $query, int $personId) => $query->where('user_id', $personId))
            ->when($filters->status, fn(Builder $query, SecurityEventStatus $status) => $query->where('status', $status))
            ->when($filters->search, fn(Builder $query, string $search) => $this->matchingSearch($query, $search));
    }

    /**
     * Ties always break newest first, except when sorting by time, where the direction applies to the tie-breaker too.
     *
     * @param Builder<SuspiciousActivityEvent> $query
     */
    #[Scope]
    protected function sortedBy(Builder $query, SecuritySortColumn $sort, SortDirection $direction): void
    {
        if ($sort === SecuritySortColumn::Time) {
            $query->orderBy('started_at', $direction->value)->orderBy('id', $direction->value);

            return;
        }

        $query->orderBy(
            match ($sort) {
                SecuritySortColumn::Person => User::query()->select('name')->whereColumn('users.id', 'suspicious_activity_events.user_id'),
                SecuritySortColumn::Type   => 'pattern',
                default                    => $sort->value,
            },
            $direction->value,
        )->orderByDesc('started_at')->orderByDesc('id');
    }

    /**
     * Matches the person's name, the subject (device or remote name) and the title, whose fixed part comes from the
     * pattern and command rule labels and is matched in PHP.
     *
     * @param Builder<SuspiciousActivityEvent> $query
     */
    private function matchingSearch(Builder $query, string $search): void
    {
        $term     = '%' . addcslashes($search, '%_\\') . '%';
        $patterns = array_filter(SuspiciousActivityPattern::cases(), fn(SuspiciousActivityPattern $pattern): bool => Str::contains($pattern->label(), $search, true));
        $rules    = array_filter(SuspiciousCommandRule::cases(), fn(SuspiciousCommandRule $rule): bool => Str::contains($rule->label(), $search, true));

        $query->where(fn(Builder $query) => $query
            ->whereHas('user', fn(Builder $query) => $query->where('name', 'like', $term))
            ->orWhere('subject', 'like', $term)
            ->when($patterns !== [], fn(Builder $query) => $query->orWhereIn('pattern', $patterns))
            ->when($rules !== [], fn(Builder $query) => $query->orWhereIn('command_rule', $rules)));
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
            'severity'             => SecurityEventSeverity::class,
            'command_rule'         => SuspiciousCommandRule::class,
            'status'               => SecurityEventStatus::class,
            'status_changed_at'    => 'immutable_datetime',
            'started_at'           => 'immutable_datetime',
            'last_occurred_at'     => 'immutable_datetime',
            'occurrences'          => 'integer',
            'critical_notified_at' => 'immutable_datetime',
        ];
    }
}
