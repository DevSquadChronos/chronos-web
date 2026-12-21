<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\TimeboxCountMode;
use App\Enums\TimeboxLimitAction;
use App\Enums\TimeboxNotificationKind;
use Carbon\CarbonImmutable;
use Database\Factories\TimeboxFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Override;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * A member's private time limit on one task.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property int $task_id
 * @property int $limit_seconds
 * @property TimeboxCountMode $counts
 * @property TimeboxLimitAction $on_limit
 * @property bool $warn_before_limit
 * @property CarbonImmutable|null $warning_sent_on
 * @property CarbonImmutable|null $limit_sent_on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'task_id', 'limit_seconds', 'counts', 'on_limit', 'warn_before_limit', 'warning_sent_on', 'limit_sent_on'])]
class Timebox extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TimeboxFactory> */
    use HasFactory;

    /** @var array<string, mixed> */
    #[Override]
    protected $attributes = [
        'warn_before_limit' => true,
    ];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Task, $this> */
    public function task(): BelongsTo
    {
        return $this->belongsTo(Task::class);
    }

    /**
     * Whether the app already showed this notification in the current period:
     * the member's day for a Today timebox, or since the last edit for All time.
     */
    public function wasSent(TimeboxNotificationKind $kind, string $today): bool
    {
        /** @var CarbonImmutable|null $sentOn */
        $sentOn = $this->getAttribute($kind->sentColumn());

        if ($sentOn === null) {
            return false;
        }

        return $this->counts === TimeboxCountMode::AllTime || $sentOn->toDateString() === $today;
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'limit_seconds'     => 'integer',
            'counts'            => TimeboxCountMode::class,
            'on_limit'          => TimeboxLimitAction::class,
            'warn_before_limit' => 'boolean',
            'warning_sent_on'   => 'immutable_date',
            'limit_sent_on'     => 'immutable_date',
        ];
    }
}
