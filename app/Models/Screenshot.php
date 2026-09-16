<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\ScreenshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $time_entry_id
 * @property Carbon $captured_at
 * @property int $duration_seconds
 * @property ?int $activity_percent
 * @property ?Carbon $deleted_at
 */
#[Fillable(['time_entry_id', 'captured_at', 'duration_seconds', 'activity_percent'])]
class Screenshot extends Model
{
    /** @use HasFactory<ScreenshotFactory> */
    use HasFactory;
    use SoftDeletes;

    /** @return BelongsTo<TimeEntry, $this> */
    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class);
    }

    protected function casts(): array
    {
        return ['captured_at' => 'datetime'];
    }
}
