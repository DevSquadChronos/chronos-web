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
            ->subject(__('Your estimates export is ready'))
            ->line(__('The estimates vs. actuals export you requested is ready.'))
            ->action(__('Download CSV'), $this->downloadUrl)
            ->line(__('This link expires on :date.', [
                'date' => $this->expiresAt->copy()->locale(app()->getLocale())->isoFormat('ll'),
            ]));
    }
}
