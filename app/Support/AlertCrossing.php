<?php

declare(strict_types = 1);

namespace App\Support;

use App\Enums\AlertNotificationKind;
use App\Models\Alert;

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

    public function payloadId(): string
    {
        return "alert-{$this->alert->id}-u{$this->memberId}-{$this->crossingKey}";
    }
}
