<?php

declare(strict_types = 1);

namespace App\Notifications;

use App\Enums\QueuePriority;
use App\Enums\ReportPeriod;
use App\Enums\ReportTab;
use App\Enums\SuspiciousCommandRule;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Queue\Attributes\Queue;

/**
 * Emailed to every active admin (except the actor) the moment a critical suspicious command opens
 * a new security event. It never carries the command text, which stays on the Security page only.
 */
#[Queue(QueuePriority::UrgentNotification->value)]
class CriticalSuspiciousCommandDetected extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        private readonly string $actorName,
        private readonly SuspiciousCommandRule $rule,
        private readonly CarbonImmutable $occurredAt,
        private readonly string $timezone,
        private readonly string $organizationSlug,
        private readonly int $actorUserId,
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
        $localTime = $this->occurredAt->setTimezone($this->timezone);
        $ruleLabel = $this->rule->label();

        return new MailMessage()
            ->subject(__('Critical security alert: :rule', ['rule' => $ruleLabel]))
            ->markdown('mail.critical-suspicious-command', [
                'actorName'      => $this->actorName,
                'ruleLabel'      => $ruleLabel,
                'occurredAt'     => $localTime,
                'timezone'       => $this->timezone,
                'investigateUrl' => $this->investigateUrl($localTime->toDateString()),
            ]);
    }

    private function investigateUrl(string $day): string
    {
        return route('reports.index', [
            'organization' => $this->organizationSlug,
            'tab'          => ReportTab::SuspiciousActivity->value,
            'period'       => ReportPeriod::Range->value,
            'start'        => $day,
            'end'          => $day,
            'person'       => [$this->actorUserId],
        ]);
    }
}
