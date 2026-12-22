<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\Task;
use App\Models\TrackingSession;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<TrackingSession>
 */
class TrackingSessionsBuilder extends Builder
{
    public function activeFor(int $userId): self
    {
        return $this
            ->where('user_id', $userId)
            ->latest('started_at')
            ->latest('id');
    }

    public function forClientSession(string $clientSessionId): self
    {
        return $this->where('client_session_id', $clientSessionId);
    }

    /**
     * @param array<int, int> $userIds
     * @param ?array<int, int> $projectIds
     */
    public function forPeopleOnProjects(array $userIds, ?array $projectIds): self
    {
        return $this
            ->whereIn('user_id', $userIds)
            ->when(
                !is_null($projectIds),
                fn(self $query) => $query->whereIn('task_id', Task::query()->whereIn('project_id', $projectIds ?? [])->select('id')),
            );
    }
}
