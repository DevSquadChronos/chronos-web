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
 * Emails every active admin (except the actor) when a critical suspicious command is detected. Called for every
 * suspicious-command trigger, including ones that merge into an already-open event (which may have been opened by a
 * warning), so a critical is never missed. A single-use claim on the event's `critical_notified_at` guarantees exactly
 * one email per event no matter how many critical triggers it gathers. The command text is never passed in — it stays
 * on the Security page only.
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

        if (!$this->claimCriticalNotification($event)) {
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

    /**
     * Claims the event's one critical notification. The conditional update is atomic, so when several critical triggers
     * for the same event race, only the first one gets the claim and sends the email.
     */
    private function claimCriticalNotification(SuspiciousActivityEvent $event): bool
    {
        return SuspiciousActivityEvent::query()
            ->whereKey($event->id)
            ->whereNull('critical_notified_at')
            ->update(['critical_notified_at' => now()]) > 0;
    }
}
