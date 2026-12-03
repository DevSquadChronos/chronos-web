<?php

declare(strict_types = 1);

namespace App\Actions\TimeOff;

use App\Models\Organization;
use App\Models\PtoRequest;
use App\Models\User;
use App\Notifications\PtoRequestSubmitted;
use App\Support\DateFormat;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Notification;

/** One mail per approver for a whole submitted batch, not one per day. */
class NotifyPtoApprovers
{
    public function __construct(private readonly ResolvePtoApprovers $resolveApprovers) {}

    /** @param Collection<int, PtoRequest> $requests */
    public function handle(Organization $organization, User $requester, Collection $requests): void
    {
        $approvers = $this->resolveApprovers->handle($organization, $requester->id);

        if ($approvers->isEmpty() || $requests->isEmpty()) {
            return;
        }

        /** @var non-empty-list<string> $days Safe: `$requests` is checked non-empty above. */
        $days = $requests
            ->sortBy(fn(PtoRequest $request): string => $request->date->toDateString())
            ->map(fn(PtoRequest $request): string => $request->date->isoFormat(DateFormat::DAY_LABEL))
            ->values()
            ->all();

        Notification::send($approvers, new PtoRequestSubmitted(
            $requester->name,
            $days,
            route('timeOff.approvals.index', ['organization' => $organization->slug]),
        ));
    }
}
