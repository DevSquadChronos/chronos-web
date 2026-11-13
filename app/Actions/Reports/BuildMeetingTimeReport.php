<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Reports\MeetingTimeReportDTO;
use App\DTO\Reports\MeetingTimeRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\User;

readonly class BuildMeetingTimeReport
{
    public function __construct(
        private MeasureMeetingTime $measureMeetingTime,
        private MeasureTrackedTime $measureTrackedTime,
    ) {}

    /** Null while nobody listed has calendar data. People without calendar data are listed last and left out of the totals. */
    public function handle(ReportQueryDTO $query): ?MeetingTimeReportDTO
    {
        $meetingSeconds = $this->measureMeetingTime->handle($query->peopleIds, $query->window);

        if (is_null($meetingSeconds)) {
            return null;
        }

        $tracked = $this->measureTrackedTime->perPerson($query->peopleIds, $query->window);

        $rows = User::query()
            ->whereIn('id', $query->peopleIds)
            ->select(['id', 'name', 'avatar'])
            ->get()
            ->map(fn(User $person) => $this->row($person, array_key_exists($person->id, $meetingSeconds) ? $meetingSeconds[$person->id] : 0, $tracked[$person->id]['trackedSeconds'] ?? 0))
            ->sort(fn(MeetingTimeRowDTO $firstRow, MeetingTimeRowDTO $secondRow) => $this->compare($firstRow, $secondRow))
            ->values();

        $withCalendar = $rows->filter(fn(MeetingTimeRowDTO $row) => !is_null($row->meetingSeconds));
        $totalMeeting = (int) $withCalendar->sum('meetingSeconds');
        $totalTracked = (int) $withCalendar->sum('trackedSeconds');

        return new MeetingTimeReportDTO(
            rows: array_values($rows->all()),
            totalMeetingSeconds: $totalMeeting,
            totalTrackedSeconds: $totalTracked,
            totalSharePercent: $this->share($totalMeeting, $totalTracked),
        );
    }

    /** A null `$meetingSeconds` means the person has no calendar data. */
    private function row(User $person, ?int $meetingSeconds, int $trackedSeconds): MeetingTimeRowDTO
    {
        return new MeetingTimeRowDTO(
            userId: $person->id,
            name: $person->name,
            avatar: $person->avatar,
            meetingSeconds: $meetingSeconds,
            trackedSeconds: $trackedSeconds,
            sharePercent: $this->share($meetingSeconds, $trackedSeconds),
        );
    }

    private function share(?int $meetingSeconds, int $trackedSeconds): ?int
    {
        return is_null($meetingSeconds) || $trackedSeconds === 0 ? null : (int) round($meetingSeconds / $trackedSeconds * 100);
    }

    /** Highest share first, then people without a share, then people without calendar data; ties by name then id. */
    private function compare(MeetingTimeRowDTO $firstRow, MeetingTimeRowDTO $secondRow): int
    {
        return ((is_null($firstRow->meetingSeconds)) <=> (is_null($secondRow->meetingSeconds)))
            ?: ((is_null($firstRow->sharePercent)) <=> (is_null($secondRow->sharePercent)))
            ?: ($secondRow->sharePercent <=> $firstRow->sharePercent)
            ?: strcmp(mb_strtolower($firstRow->name), mb_strtolower($secondRow->name))
            ?: ($firstRow->userId <=> $secondRow->userId);
    }
}
