<?php

declare(strict_types = 1);

namespace App\Actions\SuspiciousActivity;

use App\Enums\AlertNotificationKind;
use App\Enums\SuspiciousCommandRule;
use App\Events\AlertNotification;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;

class AlertAdminsOfSuspiciousCommand
{
    private const string GENERIC_RULE_NAME = 'Suspicious command';

    public function __construct(
        private readonly ResolveSuspiciousCommandRecipients $resolveRecipients,
    ) {}

    public function handle(SuspiciousActivityEvent $event, ?string $rule): void
    {
        /** @var Organization $organization */
        $organization = tenant();

        $ruleName = $rule === null ? self::GENERIC_RULE_NAME : (SuspiciousCommandRule::tryFrom($rule)?->label() ?? self::GENERIC_RULE_NAME);
        $body     = "{$event->user->name} ran a suspicious command: {$ruleName}.";

        $this->resolveRecipients->handle($organization, $event->user_id)->each(fn(int $recipientId) => event(new AlertNotification(
            recipientId: $recipientId,
            id: "suspicious-activity-event:{$event->id}:{$event->occurrences}",
            kind: AlertNotificationKind::SuspiciousCommand,
            title: 'Suspicious command detected',
            body: $body,
            organizationSlug: $organization->slug,
        )));
    }
}
