<?php

declare(strict_types = 1);

namespace App\Http\Resources;

use App\Models\PtoRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Only used on the approvals page, which is already gated by the approve permission,
 * so the per-row flags skip the permission lookup and only rule out the viewer's own requests.
 * The rejection reason is never part of it: only the requester sees it.
 *
 * @mixin PtoRequest
 */
class PtoApprovalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $isOthers = $this->user_id !== $request->user()?->id;

        $days = $this->periodDays();

        return [
            'id'              => $this->id,
            'date'            => $days->first()->date->toDateString(),
            'endDate'         => $days->last()->date->toDateString(),
            'dayCount'        => $days->count(),
            'expectedSeconds' => $days->sum('expected_seconds'),
            'partOfDay'       => $days->count() === 1 && $this->part_of_day,
            'status'          => $this->status->value,
            'requester'       => ['id' => $this->user_id, 'name' => $this->user->name, 'avatar' => $this->user->avatar],
            'approver'        => $this->isApproved() && $this->decider !== null ? ['id' => $this->decider->id, 'name' => $this->decider->name] : null,
            'decidedAt'       => $this->isApproved() ? $this->decided_at?->toIso8601String() : null,
            'canApprove'      => $isOthers && ($this->isPending() || $this->isDeclined()),
            'canDecline'      => $isOthers && $this->isPending(),
        ];
    }
}
