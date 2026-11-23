<?php

declare(strict_types = 1);

namespace App\Support;

use App\Enums\AlertNotificationKind;
use App\Models\Alert;

final readonly class AlertCrossing
{
    /** @param array{member?: string, task?: string, project?: string, hours?: int, percent?: int, estimate?: int, tracked?: int, idle?: int} $context */
    public function __construct(
        public Alert $alert,
        public int $memberId,
        public AlertNotificationKind $kind,
        public string $crossingKey,
        public array $context,
        public ?int $taskId = null,
    ) {}

    public function payloadId(): string
    {
        return "alert-{$this->alert->id}-u{$this->memberId}-{$this->crossingKey}";
    }
}
