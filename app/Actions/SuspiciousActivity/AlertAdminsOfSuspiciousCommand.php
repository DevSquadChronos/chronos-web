<?php

declare(strict_types = 1);

namespace App\Actions\SuspiciousActivity;

use App\Enums\AlertNotificationKind;
use App\Enums\SuspiciousCommandRule;
use App\Events\AlertNotification;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use Illuminate\Support\Facades\App;

class AlertAdminsOfSuspiciousCommand
{
    public function __construct(
        private readonly ResolveSuspiciousCommandRecipients $resolveRecipients,
    ) {}

    public function handle(SuspiciousActivityEvent $event, ?string $rule): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $recipients = User::query()
            ->whereKey($this->resolveRecipients->handle($organization, $event->user_id)->all())
            ->get();

        foreach ($recipients as $recipient) {
            $previousLocale = App::getLocale();
            App::setLocale($recipient->preferredLocale());

            try {
                $ruleName = $rule === null ? null : SuspiciousCommandRule::tryFrom($rule)?->label();

                event(new AlertNotification(
                    recipientId: $recipient->id,
                    id: "suspicious-activity-event:{$event->id}:{$event->occurrences}",
                    kind: AlertNotificationKind::SuspiciousCommand,
                    title: __('Suspicious command detected'),
                    body: __(':user ran a suspicious command: :rule.', [
                        'user' => $event->user->name,
                        'rule' => $ruleName ?? __('Suspicious command'),
                    ]),
                    organizationSlug: $organization->slug,
                ));
            } finally {
                App::setLocale($previousLocale);
            }
        }
    }
}
