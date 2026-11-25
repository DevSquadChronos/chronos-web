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
        $flaggedRows = array_values(array_filter($this->rows, fn(TeamSummaryRowDTO $row) => $row->isFlagged()));
        $flagged     = count($flaggedRows);
        $heading     = match ($flagged) {
            0       => 'Everyone is on track',
            1       => '1 person needs attention',
            default => "{$flagged} people need attention",
        };

        $flagCounts = [];

        foreach (TeamSummaryFlag::cases() as $flag) {
            $flagCounts[$flag->label()] = count(array_filter($flaggedRows, fn(TeamSummaryRowDTO $row) => in_array($flag, $row->flags, true)));
        }

        return new MailMessage()
            ->subject($flagged === 0 ? 'Your team last week' : "Your team last week: {$heading}")
            ->markdown('mail.weekly-team-summary', [
                'organizationName' => $this->organizationName,
                'weekLabel'        => $this->weekLabel,
                'reportsUrl'       => $this->reportsUrl,
                'reasonRole'       => $this->reasonRole,
                'heading'          => $heading,
                'peopleCount'      => count($this->rows),
                'onTrackCount'     => count($this->rows) - $flagged,
                'flagCounts'       => $flagCounts,
                'moreCount'        => max(0, $flagged - self::SHOWN_PEOPLE),
                'rows'             => array_map(fn(TeamSummaryRowDTO $row) => [
                    'name'   => $row->name,
                    'hours'  => $this->duration($row->trackedSeconds),
                    'target' => $this->duration($row->targetSeconds),
                    'flags'  => array_map(fn(TeamSummaryFlag $flag) => $flag->label(), $row->flags),
                ], array_slice($flaggedRows, 0, self::SHOWN_PEOPLE)),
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
