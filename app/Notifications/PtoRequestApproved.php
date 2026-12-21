<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Enums\QueuePriority;
use App\Support\DateFormat;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

#[Queue(QueuePriority::GeneralNotification->value)]
class PtoRequestApproved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly CarbonInterface $date,
        public readonly ?CarbonInterface $until = null,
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
        $locale = app()->getLocale();
        $day    = $this->date->copy()->locale($locale)->isoFormat(DateFormat::DAY_LABEL);

        $mail = new MailMessage()->subject(__('Your time off request was approved'));

        if (is_null($this->until) || $this->until->isSameDay($this->date)) {
            return $mail->line(__('Your request for time off on :day was approved.', ['day' => $day]));
        }

        return $mail->line(__('Your request for time off from :from to :to was approved.', [
            'from' => $day,
            'to'   => $this->until->copy()->locale($locale)->isoFormat(DateFormat::DAY_LABEL),
        ]));
    }
}
