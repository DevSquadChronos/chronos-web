<?php

declare(strict_types = 1);

namespace App\Models;

use Database\Factories\ScreenshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property ?string $client_id
 * @property int $tracking_session_period_id
 * @property int $time_entry_id
 * @property Carbon $captured_at
 * @property int $duration_seconds
 * @property ?int $keyboard_activity_percent
 * @property ?int $mouse_activity_percent
 * @property ?int $keystrokes
 * @property ?int $mouse_movements
 * @property ?string $disk
 * @property ?string $path
 * @property ?int $display_index
 * @property ?Carbon $deleted_at
 */
#[Fillable([
    'client_id',
    'tracking_session_period_id',
    'time_entry_id',
    'captured_at',
    'duration_seconds',
    'keyboard_activity_percent',
    'mouse_activity_percent',
    'keystrokes',
    'mouse_movements',
    'disk',
    'path',
    'display_index',
])]
class Screenshot extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ScreenshotFactory> */
    use HasFactory;
    use SoftDeletes;

    /** @return BelongsTo<TrackingSessionPeriod, $this> */
    public function trackingSessionPeriod(): BelongsTo
    {
        return $this->belongsTo(TrackingSessionPeriod::class);
    }

    /**
     * @param  array<int, int>   $entryIds
     * @return array<int, int>
     */
    public static function discardedSecondsByEntry(array $entryIds): array
    {
        if ($entryIds === []) {
            return [];
        }

        /** @var array<int, int> $totals */
        $totals = self::query()
            ->fromSub(
                self::query()
                    ->onlyTrashed()
                    ->whereIn('time_entry_id', $entryIds)
                    ->groupBy('time_entry_id', 'captured_at')
                    ->selectRaw('time_entry_id, max(duration_seconds) as moment_seconds'),
                'screenshots',
            )
            ->withoutGlobalScopes()
            ->groupBy('time_entry_id')
            ->selectRaw('time_entry_id, sum(moment_seconds) as discarded_seconds')
            ->pluck('discarded_seconds', 'time_entry_id')
            ->map(fn(mixed $seconds): int => (int) $seconds)
            ->all();

        return $totals;
    }

    /** @return BelongsTo<TimeEntry, $this> */
    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class);
    }

    /** @param Builder<Screenshot> $query */
    #[Scope]
    protected function lowActivity(Builder $query, int $threshold = 30): void
    {
        $query->whereRaw('ROUND((keyboard_activity_percent + mouse_activity_percent) / 2) < ?', [$threshold]);
    }

    protected function casts(): array
    {
        return ['captured_at' => 'datetime'];
    }
}
