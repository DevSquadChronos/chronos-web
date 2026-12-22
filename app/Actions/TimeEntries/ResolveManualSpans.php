<?php

declare(strict_types = 1);

namespace App\Actions\TimeEntries;

use App\Actions\Dashboard\MeasureEntryManualSeconds;
use App\Enums\TimeEntryAdjustmentAction;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use stdClass;

readonly class ResolveManualSpans
{
    public function __construct(private MeasureEntryManualSeconds $measureEntryManualSeconds) {}

    /**
     * @param  Collection<int, TimeEntry> $entries
     * @return array<int, list<array{startedAt: string, endedAt: string}>>
     */
    public function handle(Collection $entries): array
    {
        $edited = $entries->filter(fn(TimeEntry $entry): bool => $entry->isManuallyAdjusted() && !$entry->isPto());

        if ($edited->isEmpty()) {
            return [];
        }

        $adjustments = TimeEntryAdjustment::query()
            ->whereIn('time_entry_id', $edited->pluck('id')->all())
            ->orderBy('id')
            ->toBase()
            ->get(['time_entry_id', 'action', 'changes']);

        $manualSeconds = $this->measureEntryManualSeconds->handle($edited, $adjustments);
        $byEntry       = $adjustments->groupBy('time_entry_id');
        $spans         = [];

        foreach ($edited as $entry) {
            $entrySpans = $this->place($entry, $manualSeconds[$entry->id], $this->trackedStart($byEntry->get($entry->id, new Collection())));

            if ($entrySpans !== []) {
                $spans[$entry->id] = $entrySpans;
            }
        }

        return $spans;
    }

    /** @return list<array{startedAt: string, endedAt: string}> */
    private function place(TimeEntry $entry, int $seconds, ?CarbonImmutable $trackedStart): array
    {
        if ($entry->ended_at === null || $seconds <= 0) {
            return [];
        }

        $startedAt = CarbonImmutable::instance($entry->started_at);
        $endedAt   = CarbonImmutable::instance($entry->ended_at);
        $length    = (int) $startedAt->diffInSeconds($endedAt);
        $seconds   = min($seconds, $length);

        $head = $seconds < $length && $trackedStart instanceof CarbonImmutable && $trackedStart->greaterThan($startedAt)
            ? min($seconds, (int) $startedAt->diffInSeconds($trackedStart))
            : 0;

        $spans = array_filter(
            [
                ['startedAt' => $startedAt, 'endedAt' => $startedAt->addSeconds($head)],
                ['startedAt' => $endedAt->subSeconds($seconds - $head), 'endedAt' => $endedAt],
            ],
            fn(array $span): bool => $span['endedAt']->greaterThan($span['startedAt']),
        );

        return array_values(array_map(fn(array $span): array => [
            'startedAt' => $span['startedAt']->toIso8601ZuluString('millisecond'),
            'endedAt'   => $span['endedAt']->toIso8601ZuluString('millisecond'),
        ], $spans));
    }

    /** @param Collection<int, stdClass> $adjustments */
    private function trackedStart(Collection $adjustments): ?CarbonImmutable
    {
        foreach ($adjustments as $adjustment) {
            $changes  = json_decode($adjustment->changes ?? '', true) ?? [];
            $snapshot = $changes[$adjustment->action === TimeEntryAdjustmentAction::Created->value ? 'after' : 'before'] ?? [];

            if (isset($snapshot['started_at'])) {
                return CarbonImmutable::parse($snapshot['started_at']);
            }
        }

        return null;
    }
}
