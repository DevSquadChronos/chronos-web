<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\DTO\TeamSummary\TeamSummaryRowDTO;
use App\Enums\QueuePriority;
use App\Enums\TeamSummaryFlag;
use App\Support\DefaultOrganizationRoles;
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
     * @param string $role the recipient's role slug; a manager's email covers only the projects they belong to
     */
    public function __construct(
        public readonly string $organizationName,
        public readonly string $weekLabel,
        public readonly string $reportsUrl,
        public readonly string $role,
        public readonly array $rows,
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
                'organizationName' => $this->organizationName,
                'weekLabel'        => $this->weekLabel,
                'reportsUrl'       => $this->reportsUrl,
                'reasonRole'       => match ($this->role) {
                    DefaultOrganizationRoles::OWNER   => 'the owner',
                    DefaultOrganizationRoles::MANAGER => 'a project manager',
                    default                           => 'an admin',
                },
                'coversOwnProjects' => $this->coversOwnProjects(),
                'title'             => $this->title(),
                'overview'          => $this->overview($flagged),
                'flaggedCount'      => $flagged,
                'flagCounts'        => $this->flagCounts($flaggedRows),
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
     * The scope's week at a glance. Idle time excludes meetings, so the parts of the split
     * never overlap; focused work is whatever is left.
     *
     * @return array{tracked: string, people: int, onTrack: int, change: ?int, previous: string, manualPercent: int, manual: string, split: list<array{label: string, hours: string, percent: int, tone: string}>}
     */
    private function overview(int $flagged): array
    {
        $sum = fn(callable $seconds): int => array_sum(array_map($seconds, $this->rows));

        $tracked  = $sum(fn(TeamSummaryRowDTO $row) => $row->trackedSeconds);
        $previous = $sum(fn(TeamSummaryRowDTO $row) => $row->previousSeconds);
        $manual   = $sum(fn(TeamSummaryRowDTO $row) => min($row->manualSeconds, $row->trackedSeconds));
        $meetings = $sum(fn(TeamSummaryRowDTO $row) => $row->meetingSeconds);
        $idle     = $sum(fn(TeamSummaryRowDTO $row) => $row->idleSeconds);
        $percent  = fn(int $seconds): int => $tracked > 0 ? (int) round($seconds / $tracked * 100) : 0;

        $split = [
            ['label' => 'Focused work', 'seconds' => max(0, $tracked - $meetings - $manual - $idle), 'tone' => 'focused'],
            ['label' => 'Meetings', 'seconds' => $meetings, 'tone' => 'meetings'],
            ['label' => 'Added by hand', 'seconds' => $manual, 'tone' => 'manual'],
            ['label' => 'Idle', 'seconds' => $idle, 'tone' => 'idle'],
        ];

        return [
            'tracked'       => $this->hours($tracked),
            'people'        => count($this->rows),
            'onTrack'       => count($this->rows) - $flagged,
            'change'        => $previous > 0 ? (int) round(($tracked - $previous) / $previous * 100) : null,
            'previous'      => $this->hours($previous),
            'manualPercent' => $percent($manual),
            'manual'        => $this->hours($manual),
            'split'         => array_map(fn(array $part) => [
                'label'   => $part['label'],
                'hours'   => $this->hours($part['seconds']),
                'percent' => $percent($part['seconds']),
                'tone'    => $part['tone'],
            ], $split),
        ];
    }

    /** @param list<TeamSummaryRowDTO> $flaggedRows */
    private function flagCounts(array $flaggedRows): string
    {
        return implode(' · ', array_map(
            fn(TeamSummaryFlag $flag) => $flag->label() . ' ' . count(array_filter($flaggedRows, fn(TeamSummaryRowDTO $row) => in_array($flag, $row->flags, true))),
            TeamSummaryFlag::cases(),
        ));
    }

    private function coversOwnProjects(): bool
    {
        return $this->role === DefaultOrganizationRoles::MANAGER;
    }

    private function title(): string
    {
        return $this->coversOwnProjects() ? 'Your projects last week' : "{$this->organizationName} last week";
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
