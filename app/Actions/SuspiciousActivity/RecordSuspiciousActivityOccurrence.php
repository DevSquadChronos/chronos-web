<?php

declare(strict_types = 1);

namespace App\Actions\SuspiciousActivity;

use App\Enums\SecurityEventStatus;
use App\Enums\SuspiciousActivityPattern;
use App\Enums\SuspiciousCommandRule;
use App\Models\Organization;
use App\Models\SuspiciousActivityEvent;
use App\Models\SuspiciousActivityOccurrence;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Records one reported trigger and folds it into a suspicious activity event. A trigger joins the event of the same
 * person and pattern that started less than one de-duplication window away, before or after it, so a late upload
 * still lands in the right event; otherwise it starts a new one. Replaying a client event id records nothing. The
 * cache lock keeps two parallel triggers from each opening an event, and the row lock on the matched event keeps a
 * merge from overwriting another one even if the cache lock expires. A merged trigger only ever raises the event's
 * severity, taking over its command rule when it does. It keeps the review status, except that a more severe trigger
 * reopens a reviewed or dismissed event so it counts as open again; `wasChanged('status')` tells a reopened event.
 *
 * Returns the event the trigger landed in, whether it was newly opened or an existing one it merged into, so callers
 * can act on every trigger; `wasRecentlyCreated` tells a new event from a merge. A replayed trigger records nothing
 * and returns null.
 */
class RecordSuspiciousActivityOccurrence
{
    private const int LOCK_SECONDS = 10;

    private const int LOCK_WAIT_SECONDS = 5;

    /** @param array<string, string|null>|null $details
     * @throws LockTimeoutException
     */
    public function handle(int $userId, SuspiciousActivityPattern $pattern, string $clientEventId, CarbonImmutable $occurredAt, ?array $details = null, ?string $subject = null, ?string $computerName = null): ?SuspiciousActivityEvent
    {
        /** @var Organization $organization */
        $organization = tenant();

        return Cache::lock("suspicious-activity:{$organization->id}:{$userId}:{$pattern->value}", self::LOCK_SECONDS)
            ->block(self::LOCK_WAIT_SECONDS, fn(): ?SuspiciousActivityEvent => DB::transaction(
                fn(): ?SuspiciousActivityEvent => $this->record($userId, $pattern, $clientEventId, $occurredAt, $details, $subject, $computerName),
            ));
    }

    /** @param array<string, string|null>|null $details */
    private function record(int $userId, SuspiciousActivityPattern $pattern, string $clientEventId, CarbonImmutable $occurredAt, ?array $details, ?string $subject, ?string $computerName): ?SuspiciousActivityEvent
    {
        $replayed = SuspiciousActivityOccurrence::query()
            ->where('user_id', $userId)
            ->where('pattern', $pattern)
            ->where('client_event_id', $clientEventId)
            ->exists();

        if ($replayed) {
            return null;
        }

        $rule  = SuspiciousCommandRule::tryFrom((string) ($details['rule'] ?? ''));
        $event = $this->eventFor($userId, $pattern, $occurredAt, $rule, $subject);

        SuspiciousActivityOccurrence::query()->create([
            'user_id'                      => $userId,
            'suspicious_activity_event_id' => $event->id,
            'pattern'                      => $pattern,
            'client_event_id'              => $clientEventId,
            'computer_name'                => $computerName,
            'occurred_at'                  => $occurredAt,
            'details'                      => $details,
            'window_seconds'               => isset($details['window_seconds']) ? (int) $details['window_seconds'] : null,
        ]);

        return $event;
    }

    private function eventFor(int $userId, SuspiciousActivityPattern $pattern, CarbonImmutable $occurredAt, ?SuspiciousCommandRule $rule, ?string $subject): SuspiciousActivityEvent
    {
        $window   = (int) config('tracking.suspicious_activity_dedup_seconds');
        $severity = $pattern->severity($rule);

        $event = SuspiciousActivityEvent::query()
            ->where('user_id', $userId)
            ->where('pattern', $pattern)
            ->where('started_at', '>', $occurredAt->subSeconds($window))
            ->where('started_at', '<', $occurredAt->addSeconds($window))
            ->orderByRaw('ABS(TIMESTAMPDIFF(SECOND, started_at, ?))', [$occurredAt])
            ->orderBy('id')
            ->lockForUpdate()
            ->first();

        if (!$event instanceof SuspiciousActivityEvent) {
            return SuspiciousActivityEvent::query()->create([
                'user_id'          => $userId,
                'pattern'          => $pattern,
                'severity'         => $severity,
                'command_rule'     => $rule,
                'subject'          => $subject,
                'occurrences'      => 1,
                'started_at'       => $occurredAt,
                'last_occurred_at' => $occurredAt,
            ]);
        }

        $raisesSeverity = $severity->value > $event->severity->value;

        $reopens = $raisesSeverity && $event->status !== SecurityEventStatus::Open;

        $event->forceFill([
            'occurrences'       => $event->occurrences + 1,
            'started_at'        => $occurredAt->min($event->started_at),
            'last_occurred_at'  => $occurredAt->max($event->last_occurred_at),
            'severity'          => $raisesSeverity ? $severity : $event->severity,
            'command_rule'      => $raisesSeverity ? $rule : $event->command_rule,
            'subject'           => $event->subject ?? $subject,
            'status'            => $reopens ? SecurityEventStatus::Open : $event->status,
            'status_changed_by' => $reopens ? null : $event->status_changed_by,
            'status_changed_at' => $reopens ? null : $event->status_changed_at,
        ])->save();

        return $event;
    }
}
