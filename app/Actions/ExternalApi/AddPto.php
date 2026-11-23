<?php

declare(strict_types = 1);

namespace App\Actions\ExternalApi;

use App\Actions\TimeEntries\CreateTimeEntry;
use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Enums\TimeEntrySource;
use App\Exceptions\ExternalApi\PtoAlreadyExists;
use App\Exceptions\ExternalApi\PtoOverlapsRunningEntry;
use App\Models\OrganizationApiKey;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Adds a PTO: it always takes the member's finished time in its range,
 * is refused while a running timer overlaps it (the desktop app owns that entry),
 * and a member gets at most one PTO per organization-local day.
 * The lock closes the race between two requests for that day.
 */
class AddPto
{
    private const int LOCK_SECONDS = 10;

    private const int LOCK_WAIT_SECONDS = 5;

    public function __construct(
        private readonly OverwriteOverlappingEntries $overwriteOverlappingEntries,
        private readonly CreateTimeEntry $createTimeEntry,
    ) {}

    /**
     * @throws PtoAlreadyExists
     * @throws PtoOverlapsRunningEntry
     */
    public function handle(OrganizationApiKey $connection, User $member, CarbonImmutable $start, CarbonImmutable $end, string $reason): TimeEntry
    {
        $timezone  = $connection->organization->resolvedTimezone();
        $localDay  = $start->setTimezone($timezone)->startOfDay();
        $localDate = $localDay->toDateString();
        $context   = ['organization_id' => $connection->organization_id, 'user_id' => $member->id, 'date' => $localDate];

        return Cache::lock("external-api-pto:{$connection->organization_id}:{$member->id}:{$localDate}", self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, function () use ($connection, $member, $start, $end, $reason, $localDay, $localDate, $context): TimeEntry {
                if ($this->hasPtoOn($member, $localDay)) {
                    Log::info('External API PTO refused as a duplicate', $context);

                    throw PtoAlreadyExists::on($member, $localDate);
                }

                $running = $this->runningEntryOverlapping($member, $start, $end);

                if ($running instanceof TimeEntry) {
                    Log::info('External API PTO refused over a running entry', [...$context, 'time_entry_id' => $running->id]);

                    throw PtoOverlapsRunningEntry::on($member, $running);
                }

                $actor = $connection->connectedBy ?? $member;

                $entry = DB::transaction(function () use ($member, $actor, $start, $end, $reason): TimeEntry {
                    $this->overwriteOverlappingEntries->handle($member, $actor, $start, $end, $reason);

                    return $this->createTimeEntry->handle($member, $actor, [
                        'started_at'     => $start,
                        'ended_at'       => $end,
                        'project_id'     => null,
                        'task_id'        => null,
                        'new_task_title' => null,
                        'reason'         => $reason,
                        'source'         => TimeEntrySource::Pto,
                    ]);
                });

                Log::info('External API PTO added', [...$context, 'time_entry_id' => $entry->id]);

                return $entry;
            });
    }

    private function hasPtoOn(User $member, CarbonImmutable $localDay): bool
    {
        $format = new TimeEntry()->getDateFormat();

        return TimeEntry::query()
            ->where('user_id', $member->id)
            ->where('source', TimeEntrySource::Pto)
            ->where('started_at', '>=', $localDay->utc()->format($format))
            ->where('started_at', '<', $localDay->addDay()->utc()->format($format))
            ->exists();
    }

    /** A running entry covers only started_at to now, so a PTO that starts later never overlaps it. */
    private function runningEntryOverlapping(User $member, CarbonImmutable $start, CarbonImmutable $end): ?TimeEntry
    {
        if ($start->greaterThanOrEqualTo(CarbonImmutable::now())) {
            return null;
        }

        return TimeEntry::query()
            ->where('user_id', $member->id)
            ->whereNull('ended_at')
            ->where('started_at', '<', $end->format(new TimeEntry()->getDateFormat()))
            ->first();
    }
}
