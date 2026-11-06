<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Models\Task;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Task
 */
class TaskResource extends JsonResource
{
    public const string REQUESTER_ATTRIBUTE = 'requested_by_user';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'       => $this->id,
            'title'    => $this->title,
            'jira_key' => $this->jiraKey(),
            'project'  => [
                'id'   => $this->project_id,
                'name' => $this->getAttribute('project_name'),
            ],
            'tracked_seconds_today' => (int) $this->getAttribute('tracked_seconds_today'),
            'pinned_today'          => (bool) $this->getAttribute('pinned_today'),
            'requested_by'          => $this->requester(),
            'calendar_event_id'     => $this->calendar_event_id,
        ];
    }

    /** @return array<string, mixed>|null */
    private function requester(): ?array
    {
        $requester = $this->getAttribute(self::REQUESTER_ATTRIBUTE);

        if (!$requester instanceof User) {
            return null;
        }

        return [
            'id'     => $requester->id,
            'name'   => $requester->name,
            'avatar' => $requester->avatar,
        ];
    }
}
