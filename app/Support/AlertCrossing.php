<?php

declare(strict_types = 1);

namespace App\Support;

use App\Enums\AlertNotificationKind;
use App\Models\Alert;

/**
 * One detected alert crossing for a single member. Carries everything the
 * dispatcher needs to write the ledger row and broadcast to each recipient.
 */
final readonly class AlertCrossing
{
    public function __construct(
        public Alert $alert,
        public int $memberId,
        public AlertNotificationKind $kind,
        public string $crossingKey,
        public string $title,
        public string $body,
        public ?int $taskId = null,
    ) {}

    /**
     * Deterministic, stable-per-crossing id. Shared across the per-recipient
     * fan-out and across re-runs so the app can drop transport replays.
     */
    public function payloadId(): string
    {
        return "alert-{$this->alert->id}-u{$this->memberId}-{$this->crossingKey}";
    }
}
