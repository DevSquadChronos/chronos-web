<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\TrackingCommandsBuilder;
use App\Enums\TrackingCommandAction;
use App\Enums\TrackingCommandOutcome;
use App\Enums\TrackingCommandStatus;
use Carbon\CarbonImmutable;
use Database\Factories\TrackingCommandFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * A request from an AI assistant to start or pause the member's timer, which
 * the member's desktop app claims, runs and reports back on.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property int|null $task_id
 * @property TrackingCommandAction $action
 * @property TrackingCommandStatus $status
 * @property TrackingCommandOutcome|null $outcome
 * @property CarbonImmutable $expires_at
 * @property int|null $claimed_by_token_id
 * @property CarbonImmutable|null $claimed_at
 * @property CarbonImmutable|null $completed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'task_id', 'action', 'status', 'outcome', 'expires_at', 'claimed_by_token_id', 'claimed_at', 'completed_at'])]
class TrackingCommand extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TrackingCommandFactory> */
    use HasFactory;

    /** How long after expiring a claimed command is still awaited by the assistant. */
    public const int CLAIMED_GRACE_SECONDS = 5;

    protected $dateFormat = 'Y-m-d H:i:s.v';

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

    /** @param QueryBuilder $query */
    public function newEloquentBuilder($query): TrackingCommandsBuilder
    {
        return new TrackingCommandsBuilder($query);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'action'              => TrackingCommandAction::class,
            'claimed_by_token_id' => 'integer',
            'status'              => TrackingCommandStatus::class,
            'outcome'             => TrackingCommandOutcome::class,
            'expires_at'          => 'immutable_datetime',
            'claimed_at'          => 'immutable_datetime',
            'completed_at'        => 'immutable_datetime',
        ];
    }
}
