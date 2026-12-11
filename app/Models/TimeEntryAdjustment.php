<?php

declare(strict_types = 1);

namespace App\Models;

use App\Enums\TimeEntryAdjustmentAction;
use Database\Factories\TimeEntryAdjustmentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $time_entry_id
 * @property int $user_id
 * @property TimeEntryAdjustmentAction $action
 * @property string $reason
 * @property ?array<string, mixed> $changes
 * @property ?Carbon $created_at
 */
#[Fillable(['time_entry_id', 'user_id', 'action', 'reason', 'changes'])]
class TimeEntryAdjustment extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<TimeEntryAdjustmentFactory> */
    use HasFactory;

    /** @return BelongsTo<TimeEntry, $this> */
    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class);
    }

    /** @return array<string, mixed> */
    protected function casts(): array
    {
        return [
            'action'  => TimeEntryAdjustmentAction::class,
            'changes' => 'array',
        ];
    }
}
