<?php

declare(strict_types = 1);

namespace App\Http\Requests\Concerns;

use App\Support\DateFormat;
use Carbon\CarbonImmutable;

/**
 * The fields every event reported by the desktop app carries, whatever it is about.
 */
trait ReadsDesktopEvent
{
    public function clientEventId(): string
    {
        return $this->string('client_event_id')->toString();
    }

    public function computerName(): ?string
    {
        $computerName = $this->validated('computer_name');

        return is_string($computerName) && $computerName !== '' ? $computerName : null;
    }

    public function occurredAt(): CarbonImmutable
    {
        return $this->date('occurred_at', DateFormat::ISO_8601_OFFSET)->toImmutable()->utc();
    }
}
