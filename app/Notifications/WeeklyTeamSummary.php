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
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

#[Queue(QueuePriority::GeneralNotification->value)]
class WeeklyTeamSummary extends Notification implements ShouldQueue
{
    use Queueable;

    private const int SHOWN_PEOPLE = 10;

    private const string CLAIM_PREFIX = 'weekly-team-summary:';

    /**
     * @param list<TeamSummaryRowDTO> $rows everyone in the recipient's scope, flagged people first and worst first;
     *                                   the email counts them all and lists the first flagged ones
     * @param string $role the recipient's role slug; a manager's email covers only the projects they belong to
     * @param string $weekStart the Monday of the summarised week, Y-m-d
     */
    public function __construct(
        public readonly int $organizationId,
        public readonly int $recipientId,
        public readonly string $weekStart,
        public readonly string $organizationName,
        public readonly string $reportsUrl,
        public readonly string $role,
        public readonly array $rows,
    ) {}

    /**
     * The cache key that marks this recipient's summary for the week as handled, so a week is sent once.
     */
    public static function claimKey(int $organizationId, int $recipientId, string $weekStart): string
    {
        return self::CLAIM_PREFIX . "{$organizationId}:{$recipientId}:{$weekStart}";
    }

    /**
     * A delivery that fails in the queue releases the week's claim so the next run retries it.
     */
    public function failed(Throwable $exception): void
    {
        Cache::forget(self::claimKey($this->organizationId, $this->recipientId, $this->weekStart));

        Log::error('team-summaries:send failed for recipient', [
            'organization_id' => $this->organizationId,
            'user_id'         => $this->recipientId,
            'exception'       => $exception,
        ]);
    }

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
            ->subject($flagged === 0 ? $this->title() : trans_choice('{1} :title: :count person needs attention|[2,*] :title: :count people need attention', $flagged, ['title' => $this->title(), 'count' => $flagged]))
            ->markdown('mail.weekly-team-summary', [
                'organizationName'  => $this->organizationName,
                'weekLabel'         => $this->weekLabel(),
                'reportsUrl'        => $this->reportsUrl,
                'reasonText'        => $this->reason(),
                'coversOwnProjects' => $this->coversOwnProjects(),
                'title'             => $this->title(),
                'overview'          => $this->overview($flagged),
                'flaggedCount'      => $flagged,
                'flagCounts'        => $this->flagCounts($flaggedRows),
                'moreCount'         => max(0, $flagged - self::SHOWN_PEOPLE),
                'rows'              => array_map(fn(TeamSummaryRowDTO $row) => [
                    'name'   => str_replace('|', '&#124;', $row->name),
                    'hours'  => $this->duration($row->trackedSeconds),
                    'target' => $this->duration($row->targetSeconds),
                    'flags'  => array_map(fn(TeamSummaryFlag $flag) => $flag->label(), $row->flags),
                ], array_slice($flaggedRows, 0, self::SHOWN_PEOPLE)),
            ]);
    }

    /**
     * The scope's week at a glance. Each person's added-by-hand, meeting and idle time is capped at
     * what they tracked (activity can sit inside a re-added entry), so the split never passes 100%;
     * focused work is whatever is left.
     *
     * @return array{tracked: string, people: int, onTrack: int, change: ?int, previous: string, manualPercent: int, manual: string, split: list<array{label: string, hours: string, percent: int, tone: string}>}
     */
    private function overview(int $flagged): array
    {
        $tracked  = 0;
        $previous = 0;
        $manual   = 0;
        $meetings = 0;
        $idle     = 0;

        foreach ($this->rows as $row) {
            $rowManual   = min($row->manualSeconds, $row->trackedSeconds);
            $rowMeetings = min($row->meetingSeconds, $row->trackedSeconds - $rowManual);

            $tracked += $row->trackedSeconds;
            $previous += $row->previousSeconds;
            $manual += $rowManual;
            $meetings += $rowMeetings;
            $idle += min($row->idleSeconds, $row->trackedSeconds - $rowManual - $rowMeetings);
        }

        $percent = fn(int $seconds): int => $tracked > 0 ? (int) round($seconds / $tracked * 100) : 0;

        $split = [
            ['label' => __('Focused work'), 'seconds' => $tracked - $meetings - $manual - $idle, 'tone' => 'focused'],
            ['label' => __('Meetings'), 'seconds' => $meetings, 'tone' => 'meetings'],
            ['label' => __('Added by hand'), 'seconds' => $manual, 'tone' => 'manual'],
            ['label' => __('Idle'), 'seconds' => $idle, 'tone' => 'idle'],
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

    /** The summarised week, Monday to Sunday, in the language of whoever reads it. */
    public function weekLabel(): string
    {
        $monday = CarbonImmutable::parse($this->weekStart)->locale(app()->getLocale());

        return $monday->isoFormat('ddd, MMM D') . ' – ' . $monday->addDays(6)->isoFormat('ddd, MMM D');
    }

    private function title(): string
    {
        return $this->coversOwnProjects() ? __('Your projects last week') : __(':organization last week', ['organization' => $this->organizationName]);
    }

    private function reason(): string
    {
        return match ($this->role) {
            DefaultOrganizationRoles::OWNER   => __("You get this email every Monday because you're the owner of :organization on Chronos.", ['organization' => $this->organizationName]),
            DefaultOrganizationRoles::MANAGER => __("You get this email every Monday because you're a project manager of :organization on Chronos.", ['organization' => $this->organizationName]),
            default                           => __("You get this email every Monday because you're an admin of :organization on Chronos.", ['organization' => $this->organizationName]),
        };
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
