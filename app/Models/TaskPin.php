<?php

declare(strict_types = 1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Database\Factories\TaskPinFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * A member's choice to include a task in their plan for one local calendar day.
 *
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
 * @property int $task_id
 * @property CarbonImmutable $pinned_on
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'task_id', 'pinned_on'])]
class TaskPin extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TaskPinFactory> */
    use HasFactory;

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

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'pinned_on' => 'immutable_date',
        ];
    }
}
