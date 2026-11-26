<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\DTO\TeamSummary\TeamSummaryRowDTO;
use App\Enums\QueuePriority;
use App\Enums\TeamSummaryFlag;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

#[Queue(QueuePriority::GeneralNotification->value)]
class WeeklyTeamSummary extends Notification implements ShouldQueue
{
    use Queueable;

    private const int SHOWN_PEOPLE = 10;

    /**
     * @param list<TeamSummaryRowDTO> $rows everyone in the recipient's scope, flagged people first and worst first;
     *                                   the email counts them all and lists the first flagged ones
     * @param bool $coversOwnProjects true for a manager, whose email covers only the projects they belong to
     */
    public function __construct(
        public readonly string $organizationName,
        public readonly string $weekLabel,
        public readonly string $reportsUrl,
        public readonly string $reasonRole,
        public readonly array $rows,
        public readonly bool $coversOwnProjects = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $flaggedRows = array_values(array_filter($this->rows, fn(TeamSummaryRowDTO $row) => $row->isFlagged()));
        $flagged     = count($flaggedRows);

        return new MailMessage()
            ->subject($flagged === 0 ? $this->title() : "{$this->title()}: {$flagged} " . ($flagged === 1 ? 'person needs' : 'people need') . ' attention')
            ->markdown('mail.weekly-team-summary', [
                'organizationName'  => $this->organizationName,
                'weekLabel'         => $this->weekLabel,
                'reportsUrl'        => $this->reportsUrl,
                'reasonRole'        => $this->reasonRole,
                'coversOwnProjects' => $this->coversOwnProjects,
                'title'             => $this->title(),
                'overview'          => $this->overview($flagged),
                'timeSplit'         => $this->timeSplit(),
                'flaggedCount'      => $flagged,
                'flagCounts'        => implode(' · ', array_map(fn(string $label, int $count) => "{$label} {$count}", array_keys($this->flagCounts($flaggedRows)), $this->flagCounts($flaggedRows))),
                'moreCount'         => max(0, $flagged - self::SHOWN_PEOPLE),
                'rows'              => array_map(fn(TeamSummaryRowDTO $row) => [
                    'name'   => $row->name,
                    'hours'  => $this->duration($row->trackedSeconds),
                    'target' => $this->duration($row->targetSeconds),
                    'flags'  => array_map(fn(TeamSummaryFlag $flag) => $flag->label(), $row->flags),
                ], array_slice($flaggedRows, 0, self::SHOWN_PEOPLE)),
            ]);
    }

    /**
     * @return array{tracked: string, people: int, onTrack: int, change: ?int, previous: string, manualPercent: int, manual: string}
     */
    private function overview(int $flagged): array
    {
        $tracked  = array_sum(array_map(fn(TeamSummaryRowDTO $row) => $row->trackedSeconds, $this->rows));
        $previous = array_sum(array_map(fn(TeamSummaryRowDTO $row) => $row->previousSeconds, $this->rows));
        $manual   = array_sum(array_map(fn(TeamSummaryRowDTO $row) => $row->manualSeconds, $this->rows));

        return [
            'tracked'       => $this->hours($tracked),
            'people'        => count($this->rows),
            'onTrack'       => count($this->rows) - $flagged,
            'change'        => $previous > 0 ? (int) round(($tracked - $previous) / $previous * 100) : null,
            'previous'      => $this->hours($previous),
            'manualPercent' => $tracked > 0 ? (int) round(min($manual, $tracked) / $tracked * 100) : 0,
            'manual'        => $this->hours($manual),
        ];
    }

    /**
     * Where the scope's tracked time went. Idle time excludes meetings, so the parts never overlap;
     * focused work is whatever is left.
     *
     * @return array{total: string, parts: list<array{label: string, hours: string, percent: int, tone: string}>}
     */
    private function timeSplit(): array
    {
        $sum = fn(callable $seconds): int => array_sum(array_map($seconds, $this->rows));

        $tracked  = $sum(fn(TeamSummaryRowDTO $row) => $row->trackedSeconds);
        $meetings = $sum(fn(TeamSummaryRowDTO $row) => $row->meetingSeconds);
        $manual   = $sum(fn(TeamSummaryRowDTO $row) => min($row->manualSeconds, $row->trackedSeconds));
        $idle     = $sum(fn(TeamSummaryRowDTO $row) => $row->idleSeconds);

        $parts = [
            ['label' => 'Focused work', 'seconds' => max(0, $tracked - $meetings - $manual - $idle), 'tone' => 'focused'],
            ['label' => 'Meetings', 'seconds' => $meetings, 'tone' => 'meetings'],
            ['label' => 'Added by hand', 'seconds' => $manual, 'tone' => 'manual'],
            ['label' => 'Idle', 'seconds' => $idle, 'tone' => 'idle'],
        ];

        return [
            'total' => $this->hours($tracked),
            'parts' => array_map(fn(array $part) => [
                'label'   => $part['label'],
                'hours'   => $this->hours($part['seconds']),
                'percent' => $tracked > 0 ? (int) round($part['seconds'] / $tracked * 100) : 0,
                'tone'    => $part['tone'],
            ], $parts),
        ];
    }

    /**
     * @param list<TeamSummaryRowDTO> $flaggedRows
     * @return array<string, int>
     */
    private function flagCounts(array $flaggedRows): array
    {
        $counts = [];

        foreach (TeamSummaryFlag::cases() as $flag) {
            $counts[$flag->label()] = count(array_filter($flaggedRows, fn(TeamSummaryRowDTO $row) => in_array($flag, $row->flags, true)));
        }

        return $counts;
    }

    private function title(): string
    {
        return $this->coversOwnProjects ? 'Your projects last week' : "{$this->organizationName} last week";
    }

    private function hours(int $seconds): string
    {
        return number_format((int) round($seconds / CarbonImmutable::SECONDS_PER_MINUTE / CarbonImmutable::MINUTES_PER_HOUR)) . 'h';
    }

    private function duration(int $seconds): string
    {
        $minutes = intdiv($seconds + 30, CarbonImmutable::SECONDS_PER_MINUTE);
        $hours   = intdiv($minutes, CarbonImmutable::MINUTES_PER_HOUR);
        $rest    = $minutes % CarbonImmutable::MINUTES_PER_HOUR;

        return $rest === 0 ? "{$hours}h" : sprintf('%dh %02dm', $hours, $rest);
    }
}
