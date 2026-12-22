<?php

declare(strict_types = 1);

namespace App\Models;

use App\Builders\TimeEntriesBuilder;
use Carbon\CarbonInterface;
use Database\Factories\ScreenshotFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Stancl\Tenancy\Database\Concerns\BelongsToTenant;

/**
 * @property int $id
 * @property int $organization_id
 * @property int $user_id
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
 * @property ?string $thumbnail_path
 * @property ?int $display_index
 * @property ?Carbon $deleted_at
 */
#[Fillable([
    'user_id',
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
    'thumbnail_path',
    'display_index',
])]
class Screenshot extends Model
{
    use BelongsToTenant;
    /** @use HasFactory<ScreenshotFactory> */
    use HasFactory;
    use SoftDeletes;

    /** Captures whose rounded keyboard and mouse average falls below this percent count as low activity. */
    public const int LOW_ACTIVITY_THRESHOLD = 30;

    public const string ACTIVITY_AVERAGE_SQL = 'ROUND((keyboard_activity_percent + mouse_activity_percent) / 2)';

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

        /** @var array<int, int> */
        return self::query()
            ->fromSub(self::discardedMoments()->whereIn('time_entry_id', $entryIds), 'screenshots')
            ->withoutGlobalScopes()
            ->groupBy('time_entry_id')
            ->selectRaw('time_entry_id, sum(moment_seconds) as discarded_seconds')
            ->pluck('discarded_seconds', 'time_entry_id')
            ->map(fn(mixed $seconds): int => (int) $seconds)
            ->all();
    }

    /** Seconds of the entry's deleted moments captured between $start and $end, both included. */
    public static function discardedSecondsWithin(int $entryId, CarbonInterface $start, CarbonInterface $end): int
    {
        return (int) self::query()
            ->fromSub(
                self::discardedMoments()
                    ->where('time_entry_id', $entryId)
                    ->whereBetween('captured_at', [$start, $end]),
                'screenshots',
            )
            ->withoutGlobalScopes()
            ->sum('moment_seconds');
    }

    /**
     * Deleted captures grouped into moments, each moment counting its longest capture.
     *
     * @return Builder<Screenshot>
     */
    private static function discardedMoments(): Builder
    {
        return self::query()
            ->onlyTrashed()
            ->groupBy('time_entry_id', 'captured_at')
            ->selectRaw('time_entry_id, max(duration_seconds) as moment_seconds');
    }

    /**
     * Widens the requested captures to every capture of the same moments
     * (time entry and capture time), all displays included, loaded through $query.
     *
     * @param  Collection<int, Screenshot>  $screenshots
     * @param  Builder<Screenshot>          $query
     * @return Collection<int, Screenshot>
     */
    public static function wholeMoments(Collection $screenshots, Builder $query): Collection
    {
        if ($screenshots->isEmpty()) {
            return $screenshots;
        }

        $requestedMoments = $screenshots->map(fn(Screenshot $screenshot): string => $screenshot->momentKey())->unique();

        return $query
            ->whereIn('time_entry_id', $screenshots->pluck('time_entry_id')->unique()->all())
            ->whereIn('captured_at', $screenshots->pluck('captured_at')->unique()->all())
            ->get()
            ->filter(fn(Screenshot $screenshot): bool => $requestedMoments->contains($screenshot->momentKey()))
            ->values();
    }

    /**
     * Seconds the moments cover: each moment counts its longest capture once.
     *
     * @param Collection<int, Screenshot> $screenshots
     */
    public static function momentSeconds(Collection $screenshots): int
    {
        return (int) $screenshots
            ->groupBy(fn(Screenshot $screenshot): string => $screenshot->momentKey())
            ->sum(fn(Collection $moment): int => (int) $moment->max('duration_seconds'));
    }

    /** @param Collection<int, Screenshot> $screenshots */
    public static function momentCount(Collection $screenshots): int
    {
        return $screenshots->groupBy(fn(Screenshot $screenshot): string => $screenshot->momentKey())->count();
    }

    /** Identifies the moment this capture belongs to: one time entry at one capture time, across displays. */
    public function momentKey(): string
    {
        return $this->time_entry_id . '|' . $this->captured_at->toIso8601ZuluString();
    }

    /** @return BelongsTo<TimeEntry, $this> */
    public function timeEntry(): BelongsTo
    {
        return $this->belongsTo(TimeEntry::class);
    }

    /**
     * @param Builder<Screenshot> $query
     * @param ?array<int, int>    $projectIds null means every project of the member
     */
    #[Scope]
    protected function capturedBy(Builder $query, int $userId, ?array $projectIds = null): void
    {
        $query
            ->where('user_id', $userId)
            ->when(
                !is_null($projectIds),
                fn(Builder $query) => $query->whereHas('timeEntry', fn(TimeEntriesBuilder $query) => $query->whereIn('project_id', $projectIds ?? [])),
            );
    }

    /** @param Builder<Screenshot> $query */
    #[Scope]
    protected function capturedBetween(Builder $query, CarbonInterface $start, CarbonInterface $end): void
    {
        $query->where('captured_at', '>=', $start)->where('captured_at', '<', $end);
    }

    /** @param Builder<Screenshot> $query */
    #[Scope]
    protected function lowActivity(Builder $query, int $threshold = self::LOW_ACTIVITY_THRESHOLD): void
    {
        $query->whereRaw(self::ACTIVITY_AVERAGE_SQL . ' < ?', [$threshold]);
    }

    protected function casts(): array
    {
        return ['captured_at' => 'datetime'];
    }
}
