<?php

declare(strict_types = 1);

namespace App\Http\Resources\Api;

use App\Enums\TimeboxCountMode;
use App\Models\Task;
use App\Models\Timebox;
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
                'name' => $this->selectedAttribute('project_name'),
            ],
            'tracked_seconds_today'    => (int) $this->selectedAttribute('tracked_seconds_today'),
            'tracked_seconds_all_time' => (int) $this->selectedAttribute('tracked_seconds_all_time'),
            'pinned_today'             => (bool) $this->selectedAttribute('pinned_today'),
            'requested_by'             => $this->requester(),
            'calendar_event_id'        => $this->calendar_event_id,
            'timebox'                  => $this->timebox($request),
        ];
    }

    /**
     * The caller's timebox with the tracked time that counts toward it. Tracked
     * time is only known when the app sent its day window.
     *
     * @return array<string, mixed>|null
     */
    private function timebox(Request $request): ?array
    {
        $timebox = $this->whenLoaded('timeboxes', fn() => $this->timeboxes->first());

        if (!$timebox instanceof Timebox) {
            return null;
        }

        $trackedAttribute = $timebox->counts === TimeboxCountMode::AllTime ? 'tracked_seconds_all_time' : 'tracked_seconds_today';
        $trackedSeconds   = $this->selectedAttribute($trackedAttribute);
        $trackedSeconds   = $trackedSeconds === null ? null : (int) $trackedSeconds;

        return [
            ...TimeboxResource::make($timebox)->resolve($request),
            'tracked_seconds'   => $trackedSeconds,
            'remaining_seconds' => $trackedSeconds === null ? null : $timebox->limit_seconds - $trackedSeconds,
        ];
    }

    /** @return array<string, mixed>|null */
    private function requester(): ?array
    {
        $requester = $this->selectedAttribute(self::REQUESTER_ATTRIBUTE);

        if (!$requester instanceof User) {
            return null;
        }

        return [
            'id'     => $requester->id,
            'name'   => $requester->name,
            'avatar' => $requester->avatar,
        ];
    }

    /**
     * A column only some task queries select, or the requester the list attaches: null when this
     * query left it out, where reading it straight would throw under Model::shouldBeStrict().
     */
    private function selectedAttribute(string $attribute): mixed
    {
        return $this->whenHas($attribute, fn(mixed $value): mixed => $value, null);
    }
}
