<?php

declare(strict_types = 1);

namespace App\Actions\SuspiciousActivity;

use App\Enums\SuspiciousCommandRule;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use App\Notifications\CriticalSuspiciousCommandDetected;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;

/**
 * Emails every active admin (except the actor) when a critical suspicious command opens a new event.
 * Called only for a newly-opened event, so merged repeats never send a second email. The command
 * text is never passed in — it stays on the Security page only.
 */
class EmailAdminsOfCriticalSuspiciousCommand
{
    public function __construct(
        private readonly ResolveSuspiciousCommandRecipients $resolveRecipients,
    ) {}

    public function handle(SuspiciousActivityEvent $event, ?string $rule): void
    {
        $parsed = $rule === null ? null : SuspiciousCommandRule::tryFrom($rule);

        if ($parsed === null || !$parsed->isCritical()) {
            return;
        }

        /** @var Organization $organization */
        $organization = tenant();

        $recipientIds = $this->resolveRecipients->handle($organization, $event->user_id);

        if ($recipientIds->isEmpty()) {
            return;
        }

        $recipients = User::query()->whereIn('id', $recipientIds->all())->get();

        Notification::send($recipients, new CriticalSuspiciousCommandDetected(
            actorName: $event->user->name,
            ruleLabel: $parsed->label(),
            occurredAt: $event->started_at,
            timezone: $organization->resolvedTimezone(),
            organizationSlug: $organization->slug,
            actorUserId: $event->user_id,
        ));

        Log::info('Critical suspicious command email queued', [
            'organization_id'              => $organization->id,
            'suspicious_activity_event_id' => $event->id,
            'rule'                         => $parsed->value,
            'recipients'                   => $recipients->count(),
        ]);
    }
}
