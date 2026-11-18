<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Enums\QueuePriority;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

#[Queue(QueuePriority::GeneralNotification->value)]
class EstimatesExportReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $downloadUrl,
        public readonly CarbonInterface $expiresAt,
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
        return new MailMessage()
            ->subject('Your estimates export is ready')
            ->line('The estimates vs. actuals export you requested is ready.')
            ->action('Download CSV', $this->downloadUrl)
            ->line("This link expires on {$this->expiresAt->toFormattedDayDateString()}.");
    }
}
