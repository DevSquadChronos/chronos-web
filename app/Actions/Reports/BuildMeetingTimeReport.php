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
    public function __construct(private MeasureTrackedTime $measureTrackedTime) {}

    /** Meeting time is what the desktop app flagged as an active call inside tracked time, so it never exceeds tracked time. */
    public function handle(ReportQueryDTO $query): MeetingTimeReportDTO
    {
        $measured = $this->measureTrackedTime->perPerson($query->peopleIds, $query->window, $query->timeProjectIds(), withPto: false, withManual: false);

        $rows = User::query()
            ->whereIn('id', $query->peopleIds)
            ->select(['id', 'name', 'avatar'])
            ->get()
            ->map(fn(User $person): MeetingTimeRowDTO => $this->row($person, $measured[$person->id]['meetingSeconds'] ?? 0, $measured[$person->id]['trackedSeconds'] ?? 0))
            ->sort(fn(MeetingTimeRowDTO $firstRow, MeetingTimeRowDTO $secondRow): int => $this->compare($firstRow, $secondRow))
            ->values();

        $totalMeeting = (int) $rows->sum('meetingSeconds');
        $totalTracked = (int) $rows->sum('trackedSeconds');

        return new MeetingTimeReportDTO(
            rows: array_values($rows->all()),
            totalMeetingSeconds: $totalMeeting,
            totalTrackedSeconds: $totalTracked,
            totalSharePercent: $this->share($totalMeeting, $totalTracked),
        );
    }

    private function row(User $person, int $meetingSeconds, int $trackedSeconds): MeetingTimeRowDTO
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

    private function share(int $meetingSeconds, int $trackedSeconds): ?int
    {
        return $trackedSeconds === 0 ? null : (int) round($meetingSeconds / $trackedSeconds * 100);
    }

    /** Highest share first, then people without a share; ties by name then id. */
    private function compare(MeetingTimeRowDTO $firstRow, MeetingTimeRowDTO $secondRow): int
    {
        return ((is_null($firstRow->sharePercent)) <=> (is_null($secondRow->sharePercent)))
            ?: ($secondRow->sharePercent <=> $firstRow->sharePercent)
            ?: strcmp(str()->lower($firstRow->name), str()->lower($secondRow->name))
            ?: ($firstRow->userId <=> $secondRow->userId);
    }
}
