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

    private const int SHOWN_PROJECTS = 3;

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

        return new MailMessage()
            ->subject($flagged === 0 ? 'Your team last week' : "Your team last week: {$flagged} " . ($flagged === 1 ? 'person needs' : 'people need') . ' attention')
            ->markdown('mail.weekly-team-summary', [
                'organizationName' => $this->organizationName,
                'weekLabel'        => $this->weekLabel,
                'reportsUrl'       => $this->reportsUrl,
                'reasonRole'       => $this->reasonRole,
                'overview'         => $this->overview($flagged),
                'days'             => $this->days(),
                'projects'         => $this->projects(),
                'flaggedCount'     => $flagged,
                'flagCounts'       => implode(' · ', array_map(fn(string $label, int $count) => "{$label} {$count}", array_keys($this->flagCounts($flaggedRows)), $this->flagCounts($flaggedRows))),
                'moreCount'        => max(0, $flagged - self::SHOWN_PEOPLE),
                'rows'             => array_map(fn(TeamSummaryRowDTO $row) => [
                    'name'   => $row->name,
                    'hours'  => $this->duration($row->trackedSeconds),
                    'target' => $this->duration($row->targetSeconds),
                    'flags'  => array_map(fn(TeamSummaryFlag $flag) => $flag->label(), $row->flags),
                ], array_slice($flaggedRows, 0, self::SHOWN_PEOPLE)),
            ]);
    }

    /**
     * @return array{tracked: string, target: string, percent: ?int, people: int, onTrack: int, change: ?int, previous: string, manualPercent: int, manual: string}
     */
    private function overview(int $flagged): array
    {
        $tracked  = array_sum(array_map(fn(TeamSummaryRowDTO $row) => $row->trackedSeconds, $this->rows));
        $target   = array_sum(array_map(fn(TeamSummaryRowDTO $row) => $row->targetSeconds, $this->rows));
        $previous = array_sum(array_map(fn(TeamSummaryRowDTO $row) => $row->previousSeconds, $this->rows));
        $manual   = array_sum(array_map(fn(TeamSummaryRowDTO $row) => $row->manualSeconds, $this->rows));

        return [
            'tracked'       => $this->hours($tracked),
            'target'        => $this->hours($target),
            'percent'       => $target > 0 ? (int) round($tracked / $target * 100) : null,
            'people'        => count($this->rows),
            'onTrack'       => count($this->rows) - $flagged,
            'change'        => $previous > 0 ? (int) round(($tracked - $previous) / $previous * 100) : null,
            'previous'      => $this->hours($previous),
            'manualPercent' => $tracked > 0 ? (int) round(min($manual, $tracked) / $tracked * 100) : 0,
            'manual'        => $this->hours($manual),
        ];
    }

    /**
     * @return list<array{label: string, hours: string, percent: int, busiest: bool}>
     */
    private function days(): array
    {
        $totals = [];

        foreach ($this->rows as $row) {
            foreach ($row->dailySeconds as $date => $seconds) {
                $totals[$date] = ($totals[$date] ?? 0) + $seconds;
            }
        }

        ksort($totals);

        $max     = max([0, ...$totals]);
        $busiest = $max > 0 ? array_search($max, $totals, true) : null;

        return array_map(fn(string $date, int $seconds) => [
            'label'   => CarbonImmutable::parse($date)->format('D'),
            'hours'   => $this->hours($seconds),
            'percent' => $max > 0 ? (int) round($seconds / $max * 100) : 0,
            'busiest' => $date === $busiest,
        ], array_keys($totals), $totals);
    }

    /**
     * @return list<array{name: string, hours: string, percent: int}>
     */
    private function projects(): array
    {
        $totals = [];

        foreach ($this->rows as $row) {
            foreach ($row->projectSeconds as $name => $seconds) {
                $totals[$name] = ($totals[$name] ?? 0) + $seconds;
            }
        }

        arsort($totals);

        $all = array_sum($totals);

        return array_map(fn(string $name, int $seconds) => [
            'name'    => (string) $name,
            'hours'   => $this->hours($seconds),
            'percent' => $all > 0 ? (int) round($seconds / $all * 100) : 0,
        ], array_keys(array_slice($totals, 0, self::SHOWN_PROJECTS, true)), array_slice($totals, 0, self::SHOWN_PROJECTS, true));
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
