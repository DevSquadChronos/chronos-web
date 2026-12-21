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
use Illuminate\Support\HtmlString;

#[Queue(QueuePriority::GeneralNotification->value)]
class PtoRequestDeclined extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly CarbonInterface $date,
        public readonly ?CarbonInterface $until = null,
        public readonly ?string $reason = null,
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

        $mail = new MailMessage()->subject(__('Your time off request was rejected'));

        $mail = is_null($this->until) || $this->until->isSameDay($this->date)
            ? $mail->line(__('Your request for time off on :day was rejected.', ['day' => $day]))
            : $mail->line(__('Your request for time off from :from to :to was rejected.', [
                'from' => $day,
                'to'   => $this->until->copy()->locale($locale)->isoFormat(DateFormat::DAY_LABEL),
            ]));

        if (is_null($this->reason)) {
            return $mail;
        }

        return $mail->line(self::asTyped(__('Reason: :reason', ['reason' => $this->reason])));
    }

    /**
     * Typed text shows as written, on one line like every other mail line: every character Markdown or HTML
     * would act on is encoded, so no link, image, emphasis, heading or code block.
     */
    private static function asTyped(string $text): HtmlString
    {
        $line = trim((string) preg_replace('/\s+/u', ' ', $text));

        $encoded = preg_replace_callback(
            '/[\\\\`*_{}\[\]()#+\-.!|~<>&"\'=]/',
            fn(array $match): string => '&#' . ord($match[0]) . ';',
            $line,
        );

        return new HtmlString((string) $encoded);
    }
}
