<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Builders\TimeEntriesBuilder;
use App\DTO\Dashboard\TeamDashboardQueryDTO;
use App\Enums\TeamDashboardWidget;
use App\Http\Resources\CaptureResource;
use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class TeamDashboardWidgets
{
    private const int RECENT_SCREENCASTS = 6;

    public function __construct(
        private readonly TeamDashboardPeople $teamDashboardPeople,
        private readonly RankTrackedTime $rankTrackedTime,
    ) {}

    /** @return array<string, mixed> */
    public function resolve(TeamDashboardWidget $widget, TeamDashboardQueryDTO $query): array
    {
        return match ($widget) {
            TeamDashboardWidget::Summary           => $this->summary($query),
            TeamDashboardWidget::ComparePeople     => $this->comparePeople($query),
            TeamDashboardWidget::UnusualActivity   => $this->unusualActivity($query),
            TeamDashboardWidget::RecentScreencasts => $this->recentScreencasts($query),
            TeamDashboardWidget::TopProjects       => $this->topProjects($query),
            TeamDashboardWidget::TopTasks          => $this->topTasks($query),
        };
    }

    /** @return array{trackedSeconds: int, manualSeconds: int, idleSeconds: int, meetingSeconds: int, peopleCount: int, workingNowCount: int} */
    public function summary(TeamDashboardQueryDTO $query): array
    {
        return $this->teamDashboardPeople->summary($query);
    }

    /** @return array{rows: array<int, array<string, mixed>>} */
    public function comparePeople(TeamDashboardQueryDTO $query): array
    {
        return $this->teamDashboardPeople->comparePeople($query);
    }

    /** @return array{alerts: array<int, array<string, mixed>>} */
    public function unusualActivity(TeamDashboardQueryDTO $query): array
    {
        return $this->teamDashboardPeople->alerts($query);
    }

    /** @return array{data: array<int, array<string, mixed>>} */
    public function recentScreencasts(TeamDashboardQueryDTO $query): array
    {
        $peopleIds = $query->screencastPeopleIds ?? [];

        if ($peopleIds === []) {
            return ['data' => []];
        }

        $data = Screenshot::query()
            ->whereKey($this->latestScreenshotIdPerPerson($query, $peopleIds))
            ->with(['timeEntry:id,user_id', 'timeEntry.user:id,name,avatar,avatar_path'])
            ->orderByDesc('captured_at')
            ->orderBy('id')
            ->get()
            ->map(fn(Screenshot $screenshot) => [
                ...CaptureResource::make($screenshot)->resolve(),
                'person' => [
                    'id'     => $screenshot->timeEntry->user->id,
                    'name'   => $screenshot->timeEntry->user->name,
                    'avatar' => $screenshot->timeEntry->user->avatar,
                ],
            ])
            ->all();

        return ['data' => $data];
    }

    /** @return array{totalSeconds: int, slices: array<int, array{key: string, label: string, seconds: int, percentage: int}>} */
    public function topProjects(TeamDashboardQueryDTO $query): array
    {
        return $this->rankTrackedTime->projects($this->entries($query));
    }

    /** @return array{tasks: array<int, array{key: string, title: ?string, projectId: int, projectName: string, seconds: int}>} */
    public function topTasks(TeamDashboardQueryDTO $query): array
    {
        return $this->rankTrackedTime->tasks($this->entries($query));
    }

    /**
     * @param array<int, int> $peopleIds
     * @return array<int, int>
     */
    private function latestScreenshotIdPerPerson(TeamDashboardQueryDTO $query, array $peopleIds): array
    {
        /** @var Organization $organization */
        $organization = tenant();

        $format = new Screenshot()->getDateFormat();

        $ranked = Screenshot::query()
            ->join('time_entries', 'time_entries.id', '=', 'screenshots.time_entry_id')
            ->where('screenshots.organization_id', $organization->id)
            ->where('time_entries.organization_id', $organization->id)
            ->whereNull('time_entries.deleted_at')
            ->whereIn('time_entries.user_id', $peopleIds)
            ->when($query->timeProjectIds !== null, fn(Builder $screenshots) => $screenshots->whereIn('time_entries.project_id', $query->timeProjectIds ?? []))
            ->where('screenshots.captured_at', '>=', $query->window->from->format($format))
            ->where('screenshots.captured_at', '<', $query->window->to->format($format))
            ->select('screenshots.id', 'screenshots.captured_at')
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY time_entries.user_id ORDER BY screenshots.captured_at DESC, screenshots.display_index, screenshots.id) as person_rank');

        return DB::query()
            ->fromSub($ranked, 'ranked')
            ->where('person_rank', 1)
            ->orderByDesc('captured_at')
            ->orderBy('id')
            ->limit(self::RECENT_SCREENCASTS)
            ->pluck('id')
            ->map(fn(int | string $id) => (int) $id)
            ->all();
    }

    private function entries(TeamDashboardQueryDTO $query): TimeEntriesBuilder
    {
        return TimeEntry::query()->forPeopleBetween($query->peopleIds, $query->window->from, $query->window->to, $query->timeProjectIds);
    }
}
