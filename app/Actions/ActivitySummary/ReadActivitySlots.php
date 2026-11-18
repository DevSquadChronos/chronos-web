<?php

declare(strict_types = 1);

namespace App\Actions\ActivitySummary;

use App\Models\ActivityHour;
use App\Models\ActivitySlot;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Partial aggregates of people's activity over a time range: from the summary for the time it already covers (everything
 * until about 15 minutes ago, today included), whole hours from `activity_hours` when the grouping allows it and 5-minute
 * slots otherwise, and from rows built live from the raw samples for the rest. Each part is aggregated on its own (the
 * summarized one straight off its index) and only those small results are joined, so readers re-add sums and counts
 * over both and divide last: where the split falls never changes a figure.
 */
class ReadActivitySlots
{
    public function __construct(private readonly BuildActivitySlotRows $buildActivitySlotRows) {}

    /**
     * @param array<int, int> $userIds
     * @param Closure(Builder): Builder $aggregate groups slot rows (columns user_id, slot_start, project_id, covered, covering_project_id, in_timer_period, samples, activity_sum, idle_units, zero_samples, meeting_samples) into sums the caller re-adds
     * @param bool $includeRunning running entries count as tracked time; the summary always includes them, so false reads everything live
     * @param bool $byHour the aggregate's grouping never changes inside a UTC hour (no :30 or :45 day boundary, no 10-minute blocks), so whole hours can be read from `activity_hours`
     */
    public function handle(Organization $organization, array $userIds, CarbonImmutable $from, CarbonImmutable $to, Closure $aggregate, bool $includeRunning = true, bool $byHour = false): Builder
    {
        $summarizedUntil = $includeRunning ? $organization->activity_summarized_until : null;
        $split           = $summarizedUntil === null ? $from : $from->max($to->min($summarizedUntil));

        $live = $aggregate(DB::query()->fromSub($this->buildActivitySlotRows->handle($userIds, $split, $to, $includeRunning), 'slots'));

        if ($split->lessThanOrEqualTo($from)) {
            return $live;
        }

        $format = new ActivitySlot()->getDateFormat();
        $parts  = [$live];
        $slots  = [[$from, $split]];

        if ($byHour) {
            $firstHour = $from->utc()->minute === 0 && $from->second === 0 ? $from->utc() : $from->utc()->startOfHour()->addHour();
            $lastHour  = $split->utc()->startOfHour();

            if ($firstHour->lessThan($lastHour)) {
                $parts[] = $aggregate(ActivityHour::query()
                    ->where('organization_id', $organization->id)
                    ->whereIn('user_id', $userIds)
                    ->where('slot_start', '>=', $firstHour->format($format))
                    ->where('slot_start', '<', $lastHour->format($format))
                    ->toBase());

                $slots = [[$from, $firstHour], [$lastHour, $split]];
            }
        }

        foreach ($slots as [$slotsFrom, $slotsTo]) {
            if ($slotsFrom->lessThan($slotsTo)) {
                $parts[] = $aggregate(ActivitySlot::query()
                    ->where('organization_id', $organization->id)
                    ->whereIn('user_id', $userIds)
                    ->where('slot_start', '>=', $slotsFrom->format($format))
                    ->where('slot_start', '<', $slotsTo->format($format))
                    ->toBase());
            }
        }

        $union = array_shift($parts);

        foreach ($parts as $part) {
            $union->unionAll($part);
        }

        return $union;
    }
}
