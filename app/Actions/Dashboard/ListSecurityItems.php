<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\DTO\Dashboard\CompanyDashboardQueryDTO;
use App\Models\SuspiciousActivityEvent;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Suspicious activity events of the people in scope that started inside the period, newest first, one page at a
 * time. Uses the same events and scope as the suspicious activity report, so the list and its counts always match.
 */
class ListSecurityItems
{
    private const int PER_PAGE = 10;

    private const string PAGE_NAME = 'securityItemsPage';

    /**
     * @return LengthAwarePaginator<int, array{id: int, userId: int, name: string, pattern: string, action: string, startedAt: string, occurrences: int, computerName: string|null, details: array<string, string|int|null>}>
     */
    public function handle(CompanyDashboardQueryDTO $query): LengthAwarePaginator
    {
        return SuspiciousActivityEvent::query()
            ->forPeopleBetween($query->userIds, $query->window->from, $query->window->to)
            ->with(['user:id,name', 'firstTrigger'])
            ->orderByDesc('started_at')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE, pageName: self::PAGE_NAME)
            ->through(fn(SuspiciousActivityEvent $event) => [
                'id'           => $event->id,
                'userId'       => $event->user_id,
                'name'         => $event->user->name,
                'pattern'      => $event->pattern->value,
                'action'       => $event->pattern->action(),
                'startedAt'    => $event->started_at->utc()->toIso8601ZuluString(),
                'occurrences'  => $event->occurrences,
                'computerName' => $event->firstTrigger?->computer_name,
                'details'      => [],
            ]);
    }
}
