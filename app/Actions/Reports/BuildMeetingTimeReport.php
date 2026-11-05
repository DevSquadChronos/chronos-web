<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Reports\MeetingTimeReportDTO;
use App\DTO\Reports\MeetingTimeRowDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Models\User;

class BuildMeetingTimeReport
{
    public function __construct(
        private readonly MeasureMeetingTime $measureMeetingTime,
        private readonly MeasureTrackedTime $measureTrackedTime,
    ) {}

    /** Null while the meeting data source is unavailable. */
    public function handle(ReportQueryDTO $query): ?MeetingTimeReportDTO
    {
        $meetingSeconds = $this->measureMeetingTime->handle($query->peopleIds, $query->window);

        if ($meetingSeconds === null) {
            return null;
        }

        $tracked = $this->measureTrackedTime->perPerson($query->peopleIds, $query->window);

        $rows = User::query()
            ->whereIn('id', $query->peopleIds)
            ->get(['id', 'name', 'avatar'])
            ->map(fn(User $person) => $this->row($person, $meetingSeconds[$person->id] ?? 0, $tracked[$person->id]['trackedSeconds'] ?? 0))
            ->sort(fn(MeetingTimeRowDTO $a, MeetingTimeRowDTO $b) => $this->compare($a, $b))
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

    /** Highest share first, people without a share last, ties by name then id. */
    private function compare(MeetingTimeRowDTO $a, MeetingTimeRowDTO $b): int
    {
        return (($a->sharePercent === null) <=> ($b->sharePercent === null))
            ?: ($b->sharePercent <=> $a->sharePercent)
            ?: strcmp(mb_strtolower($a->name), mb_strtolower($b->name))
            ?: ($a->userId <=> $b->userId);
    }
}
