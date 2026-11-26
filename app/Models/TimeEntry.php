<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\TimeEntriesBuilder;
use App\Enums\TimeEntrySource;
use App\Observers\TimeEntryObserver;
use Carbon\CarbonInterface;
use Database\Factories\TimeEntryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property ?int $project_id
 * @property ?int $task_id
 * @property TimeEntrySource $source
 * @property int $user_id
 * @property Carbon $started_at
 * @property ?Carbon $ended_at
 * @property int $captured_seconds
 * @property int $tracked_seconds
 * @property ?Carbon $manually_adjusted_at
 * @property ?string $time_doctor_key
 * @property ?Carbon $created_at
 * @property ?Carbon $updated_at
 * @property ?Carbon $deleted_at
 */
#[Fillable([
    'project_id',
    'task_id',
    'source',
    'user_id',
    'started_at',
    'ended_at',
    'captured_seconds',
    'tracked_seconds',
    'manually_adjusted_at',
    'time_doctor_key',
])]
#[ObservedBy(TimeEntryObserver::class)]
class TimeEntry extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TimeEntryFactory> */
    use HasFactory;
    use SoftDeletes;

    #[\Override]
    protected $dateFormat = 'Y-m-d H:i:s.v';

    /** @var array<string, mixed> */
    #[\Override]
    protected $attributes = [
        'source' => 'tracked',
    ];

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<TimeEntryAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(TimeEntryAdjustment::class);
    }

    public function isManuallyAdjusted(): bool
    {
        return $this->manually_adjusted_at !== null;
    }

    public function isPto(): bool
    {
        return $this->source === TimeEntrySource::Pto;
    }

    public function isRunning(): bool
    {
        return $this->ended_at === null;
    }

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): TimeEntriesBuilder
    {
        return new TimeEntriesBuilder($query);
    }

    /** @return HasMany<Screenshot, $this> */
    public function screenshots(): HasMany
    {
        return $this->hasMany(Screenshot::class);
    }

    protected function casts(): array
    {
        return [
            'started_at'           => 'datetime',
            'ended_at'             => 'datetime',
            'manually_adjusted_at' => 'datetime',
            'source'               => TimeEntrySource::class,
        ];
    }

    /** @param Builder<TimeEntry> $query */
    #[Scope]
    protected function startedBetween(Builder $query, CarbonInterface $from, CarbonInterface $to): void
    {
        $query->whereBetween('started_at', [
            $from->format($this->getDateFormat()),
            $to->format($this->getDateFormat()),
        ]);
    }
}
