<?php

declare(strict_types = 1);

namespace App\Actions\ActivitySummary;

use App\Models\ActivityHour;
use App\Models\ActivitySlot;
use App\Models\Organization;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SummarizeActivitySlots
{
    public const int LOCK_SECONDS = 660;

    public const int LOCK_WAIT_SECONDS = 10;

    private const array COLUMNS = ['user_id', 'slot_start', 'project_id', 'covered', 'covering_project_id', 'in_timer_period', 'samples', 'activity_sum', 'idle_units', 'zero_samples', 'meeting_samples'];

    public function __construct(private readonly BuildActivitySlotRows $buildActivitySlotRows) {}

    /** @param array<int, int> $userIds */
    public function handle(Organization $organization, array $userIds, CarbonImmutable $from, CarbonImmutable $to): void
    {
        $from = ActivitySlot::slotStart($from);
        $to   = ActivitySlot::slotStart($to->subSecond())->addSeconds(ActivitySlot::SLOT_SECONDS);

        if ($userIds === [] || $from->greaterThanOrEqualTo($to)) {
            return;
        }

        $format = new ActivitySlot()->getDateFormat();
        $rows   = DB::query()
            ->fromSub($this->buildActivitySlotRows->handle($userIds, $from, $to), 'slot_rows')
            ->selectRaw('? as organization_id', [$organization->id])
            ->addSelect(self::COLUMNS);

        Cache::lock("activity-summary:{$organization->id}", self::LOCK_SECONDS)->block(self::LOCK_WAIT_SECONDS, function () use ($organization, $userIds, $from, $to, $format, $rows): void {
            self::transaction(function () use ($organization, $userIds, $from, $to, $format, $rows): void {
                ActivitySlot::query()
                    ->where('organization_id', $organization->id)
                    ->whereIn('user_id', $userIds)
                    ->where('slot_start', '>=', $from->format($format))
                    ->where('slot_start', '<', $to->format($format))
                    ->delete();

                DB::table('activity_slots')->insertUsing(['organization_id', ...self::COLUMNS], $rows);

                $this->rebuildHours($organization, $userIds, $from->startOfHour(), $to->subSecond()->startOfHour()->addHour(), $format);
            });
        });
    }

    /**
     * Runs a summary write in a READ COMMITTED transaction. Under REPEATABLE READ an INSERT … SELECT takes shared
     * next-key locks on every `activities` row it reads, gap after the window included, so the desktop app's sample
     * inserts would wait or deadlock for as long as the write runs. READ COMMITTED reads the samples as a snapshot.
     *
     * @param Closure(): void $write
     */
    public static function transaction(Closure $write): void
    {
        if (DB::transactionLevel() === 0) {
            DB::statement('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
        }

        DB::transaction($write);
    }

    /**
     * @param array<int, int> $userIds
     */
    private function rebuildHours(Organization $organization, array $userIds, CarbonImmutable $from, CarbonImmutable $to, string $format): void
    {
        ActivityHour::query()
            ->where('organization_id', $organization->id)
            ->whereIn('user_id', $userIds)
            ->where('slot_start', '>=', $from->format($format))
            ->where('slot_start', '<', $to->format($format))
            ->delete();

        $hours = ActivitySlot::query()
            ->where('organization_id', $organization->id)
            ->whereIn('user_id', $userIds)
            ->where('slot_start', '>=', $from->format($format))
            ->where('slot_start', '<', $to->format($format))
            ->toBase()
            ->select('organization_id', 'user_id')
            ->selectRaw("DATE_FORMAT(slot_start, '%Y-%m-%d %H:00:00') as hour_start")
            ->addSelect('project_id', 'covered', 'covering_project_id', 'in_timer_period')
            ->selectRaw('SUM(samples), SUM(activity_sum), SUM(idle_units), SUM(zero_samples), SUM(meeting_samples)')
            ->groupBy('organization_id', 'user_id', 'hour_start', 'project_id', 'covered', 'covering_project_id', 'in_timer_period');

        DB::table('activity_hours')->insertUsing(['organization_id', ...self::COLUMNS], $hours);
    }
}
