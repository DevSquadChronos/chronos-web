<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Enums\QueuePriority;
use App\Support\DateFormat;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

#[Queue(QueuePriority::GeneralNotification->value)]
class PtoRequestSubmitted extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param non-empty-list<string> $days days off as Y-m-d, ascending; formatted per recipient in the language they read */
    public function __construct(
        public readonly string $requesterName,
        public readonly array $days,
        public readonly string $approvalsUrl,
    ) {
        $this->afterCommit();
    }

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $formattedDays = array_map(
            fn(string $day): string => CarbonImmutable::parse($day)->isoFormat(DateFormat::DAY_LABEL),
            $this->days,
        );

        return new MailMessage()
            ->subject(__(':name requested time off', ['name' => $this->requesterName]))
            ->line(__(':name requested time off on: :days.', [
                'name' => $this->requesterName,
                'days' => implode(', ', $formattedDays),
            ]))
            ->action(__('Review requests'), $this->approvalsUrl);
    }
}
