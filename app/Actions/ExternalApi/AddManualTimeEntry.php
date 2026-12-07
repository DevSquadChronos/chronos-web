<?php

declare(strict_types = 1);

namespace App\Actions\ExternalApi;

use App\Actions\TimeEntries\CreateTimeEntry;
use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Enums\TimeEntrySource;
use App\Exceptions\ExternalApi\TimeOverlapsPto;
use App\Exceptions\ExternalApi\TimeOverlapsRunningEntry;
use App\Models\OrganizationApiKey;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Adds a manual time entry for a member: it always takes the member's finished time in its range,
 * is refused while a running timer overlaps it (the desktop app owns that entry),
 * and is refused over a PTO, which is locked.
 */
class AddManualTimeEntry
{
    public function __construct(
        private readonly OverwriteOverlappingEntries $overwriteOverlappingEntries,
        private readonly CreateTimeEntry $createTimeEntry,
        private readonly FindRunningEntryOverlap $findRunningEntryOverlap,
    ) {}

    /**
     * @throws TimeOverlapsPto
     * @throws TimeOverlapsRunningEntry
     */
    public function handle(
        OrganizationApiKey $connection,
        User $member,
        CarbonImmutable $start,
        CarbonImmutable $end,
        int $projectId,
        ?int $taskId,
        string $reason,
    ): TimeEntry {
        $context = ['organization_id' => $connection->organization_id, 'user_id' => $member->id, 'project_id' => $projectId];

        $pto = $this->ptoOverlapping($member, $start, $end);

        if ($pto instanceof TimeEntry) {
            Log::info('External API time refused over a PTO', [...$context, 'time_entry_id' => $pto->id]);

            throw TimeOverlapsPto::on($member, $pto);
        }

        $running = $this->findRunningEntryOverlap->handle($member, $start, $end);

        if ($running instanceof TimeEntry) {
            Log::info('External API time refused over a running entry', [...$context, 'time_entry_id' => $running->id]);

            throw TimeOverlapsRunningEntry::on($member, $running);
        }

        $actor = $connection->connectedBy ?? $member;

        $entry = DB::transaction(function () use ($member, $actor, $start, $end, $projectId, $taskId, $reason): TimeEntry {
            $this->overwriteOverlappingEntries->handle($member, $actor, $start, $end, $reason);

            return $this->createTimeEntry->handle($member, $actor, [
                'started_at'     => $start,
                'ended_at'       => $end,
                'project_id'     => $projectId,
                'task_id'        => $taskId,
                'new_task_title' => null,
                'reason'         => $reason,
                'source'         => TimeEntrySource::Manual,
            ]);
        });

        Log::info('External API time added', [...$context, 'time_entry_id' => $entry->id]);

        return $entry;
    }

    private function ptoOverlapping(User $member, CarbonImmutable $start, CarbonImmutable $end): ?TimeEntry
    {
        return TimeEntry::query()
            ->where('user_id', $member->id)
            ->where('source', TimeEntrySource::Pto)
            ->overlapping($start, $end)
            ->first();
    }
}
