<?php

declare(strict_types = 1);

namespace App\Actions\Security;

use App\DTO\Security\SecurityFiltersDTO;
use App\Models\SuspiciousActivityEvent;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;

class ListSecurityEvents
{
    private const int PER_PAGE = 25;

    /**
     * One page of the filtered events. A page past the end falls back to the last page.
     *
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function handle(SecurityFiltersDTO $filters, User $viewer): LengthAwarePaginator
    {
        $query = SuspiciousActivityEvent::query()
            ->with(['user', 'statusChangedBy'])
            ->forSecurityListing($filters);

        $events = $query->clone()->paginate(self::PER_PAGE);

        if ($events->isEmpty() && $events->currentPage() > 1) {
            $events = $query->paginate(self::PER_PAGE, ['*'], 'page', $events->lastPage());
        }

        return $events
            ->onEachSide(1)
            ->withQueryString()
            ->through(fn(SuspiciousActivityEvent $event) => $this->row($event, $viewer));
    }

    /** @return array<string, mixed> */
    private function row(SuspiciousActivityEvent $event, User $viewer): array
    {
        return [
            'id'              => $event->id,
            'startedAt'       => $event->started_at->utc()->toIso8601String(),
            'severity'        => strtolower($event->severity->name),
            'type'            => $event->securityType()->value,
            'title'           => $event->title(),
            'person'          => ['id' => $event->user->id, 'name' => $event->user->name, 'avatar' => $event->user->avatar],
            'status'          => $event->status->value,
            'occurrences'     => $event->occurrences,
            'lastOccurredAt'  => $event->last_occurred_at->utc()->toIso8601String(),
            'statusChangedBy' => $event->statusChangedBy?->name,
            'statusChangedAt' => $event->status_changed_at?->utc()->toIso8601String(),
            'computer'        => null,
            'details'         => [],
            'dayUrl'          => null,
            'canChangeStatus' => $event->user_id !== $viewer->id,
        ];
    }
}
