<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Enums\TimeboxNotificationKind;
use App\Models\Organization;
use App\Models\Timebox;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Timebox
 */
class TimeboxResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $today = CarbonImmutable::now(Organization::currentTimezone())->toDateString();

        return [
            'task_id'           => $this->task_id,
            'limit_seconds'     => $this->limit_seconds,
            'counts'            => $this->counts->value,
            'on_limit'          => $this->on_limit->value,
            'pauses_timer'      => $this->on_limit->pausesTimer(),
            'warn_before_limit' => $this->warn_before_limit,
            'warning_sent'      => $this->warn_before_limit && $this->wasSent(TimeboxNotificationKind::Warning, $today),
            'limit_sent'        => $this->wasSent(TimeboxNotificationKind::Limit, $today),
        ];
    }
}
