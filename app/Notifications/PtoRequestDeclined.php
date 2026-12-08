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
class PtoRequestDeclined extends Notification implements ShouldQueue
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
        $day = $this->date->copy()->locale(app()->getLocale())->isoFormat(DateFormat::DAY_LABEL);

        $mail = new MailMessage()->subject(__('Your time off request was declined'));

        if (is_null($this->until) || $this->until->isSameDay($this->date)) {
            return $mail->line(__('Your request for time off on :day was declined.', ['day' => $day]));
        }

        return $mail->line(__('Your request for time off from :from to :to was declined.', [
            'from' => $day,
            'to'   => $this->until->copy()->locale(app()->getLocale())->isoFormat(DateFormat::DAY_LABEL),
        ]));
    }
}
