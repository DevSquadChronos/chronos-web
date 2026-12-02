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

class ReadActivitySlots
{
    public function __construct(private readonly BuildActivitySlotRows $buildActivitySlotRows) {}

    /**
     * @param array<int, int> $userIds
     * @param Closure(Builder): Builder $aggregate
     * @param bool $includeRunning
     * @param bool $byHour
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
