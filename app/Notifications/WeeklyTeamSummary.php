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
use Illuminate\Support\Str;

#[Queue(QueuePriority::GeneralNotification->value)]
class WeeklyTeamSummary extends Notification implements ShouldQueue
{
    use Queueable;

    /**
     * @param list<TeamSummaryRowDTO> $rows sorted the way they are shown
     */
    public function __construct(
        public readonly string $organizationName,
        public readonly string $weekLabel,
        public readonly string $reportsUrl,
        public readonly string $reasonRole,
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
        $flagged = count(array_filter($this->rows, fn(TeamSummaryRowDTO $row) => $row->isFlagged()));
        $heading = $flagged === 0
            ? 'Everyone is on track'
            : $flagged . ' ' . Str::plural('person', $flagged) . ' ' . ($flagged === 1 ? 'needs' : 'need') . ' attention';

        return new MailMessage()
            ->subject($flagged === 0 ? 'Your team last week' : "Your team last week: {$heading}")
            ->markdown('mail.weekly-team-summary', [
                'organizationName' => $this->organizationName,
                'weekLabel'        => $this->weekLabel,
                'reportsUrl'       => $this->reportsUrl,
                'reasonRole'       => $this->reasonRole,
                'heading'          => $heading,
                'rows'             => array_map(fn(TeamSummaryRowDTO $row) => [
                    'name'   => $row->name,
                    'hours'  => $this->duration($row->trackedSeconds),
                    'target' => $this->duration($row->targetSeconds),
                    'flags'  => array_map(fn(TeamSummaryFlag $flag) => $flag->label(), $row->flags),
                ], $this->rows),
            ]);
    }

    private function duration(int $seconds): string
    {
        $minutes = intdiv($seconds + 30, CarbonImmutable::SECONDS_PER_MINUTE);
        $hours   = intdiv($minutes, CarbonImmutable::MINUTES_PER_HOUR);
        $rest    = $minutes % CarbonImmutable::MINUTES_PER_HOUR;

        return $rest === 0 ? "{$hours}h" : sprintf('%dh %02dm', $hours, $rest);
    }
}
