<?php

declare(strict_types = 1);

namespace App\Actions\Dashboard;

use App\Builders\TimeEntriesBuilder;
use App\Models\Project;
use App\Models\Task;
use Illuminate\Support\Collection;

class RankTrackedTime
{
    private const int TOP_LIMIT = 5;

    /** @return array{totalSeconds: int, slices: array<int, array{key: string, label: string, seconds: int, percentage: int}>} */
    public function projects(TimeEntriesBuilder $entries): array
    {
        /** @var Collection<int, object{project_id: int|string|null, seconds: int|string}> $totals */
        $totals = $entries
            ->toBase()
            ->select('project_id')
            ->selectRaw('SUM(tracked_seconds) as seconds')
            ->groupBy('project_id')
            ->havingRaw('SUM(tracked_seconds) > 0')
            ->get();

        if ($totals->isEmpty()) {
            return ['totalSeconds' => 0, 'slices' => []];
        }

        $labels = $this->projectNames($totals->pluck('project_id'));

        $ranked = $totals
            ->map(fn(object $row) => [
                'key'     => (string) $row->project_id,
                'label'   => $row->project_id === null ? __('PTO') : ($labels[(int) $row->project_id] ?? __('Unknown')),
                'seconds' => (int) $row->seconds,
            ])
            ->sort(fn(array $a, array $b) => $b['seconds'] <=> $a['seconds'] ?: $a['label'] <=> $b['label'])
            ->values();

        $otherSeconds = (int) $ranked->slice(self::TOP_LIMIT)->sum('seconds');
        $totalSeconds = (int) $totals->sum('seconds');

        $slices = $ranked->take(self::TOP_LIMIT)
            ->when($otherSeconds > 0, fn(Collection $slices) => $slices->push(['key' => 'other', 'label' => __('Other'), 'seconds' => $otherSeconds]))
            ->map(fn(array $slice) => [...$slice, 'percentage' => (int) round($slice['seconds'] / $totalSeconds * 100)])
            ->values()
            ->all();

        return ['totalSeconds' => $totalSeconds, 'slices' => $slices];
    }

    /** @return array{tasks: array<int, array{key: string, title: ?string, projectId: int, projectName: string, seconds: int}>} */
    public function tasks(TimeEntriesBuilder $entries): array
    {
        /** @var Collection<int, object{project_id: int|string|null, task_id: int|string|null, seconds: int|string}> $totals */
        $totals = $entries
            ->toBase()
            ->select('project_id', 'task_id')
            ->selectRaw('SUM(tracked_seconds) as seconds')
            ->groupBy('project_id', 'task_id')
            ->havingRaw('SUM(tracked_seconds) > 0')
            ->orderByDesc('seconds')
            ->orderBy('project_id')
            ->orderBy('task_id')
            ->limit(self::TOP_LIMIT)
            ->get();

        $projectNames = $this->projectNames($totals->pluck('project_id'));

        /** @var array<int, string> $taskTitles */
        $taskTitles = Task::query()->whereIn('id', $totals->pluck('task_id')->filter())->pluck('title', 'id')->all();

        $tasks = $totals
            ->map(function (object $row) use ($projectNames, $taskTitles) {
                $projectId = (int) $row->project_id;
                $taskId    = $row->task_id === null ? null : (int) $row->task_id;

                return [
                    'key'         => "{$projectId}:" . ($taskId ?? 'none'),
                    'title'       => $taskId === null ? null : ($taskTitles[$taskId] ?? null),
                    'projectId'   => $projectId,
                    'projectName' => $row->project_id === null ? __('PTO') : ($projectNames[$projectId] ?? __('Unknown')),
                    'seconds'     => (int) $row->seconds,
                ];
            })
            ->all();

        return ['tasks' => $tasks];
    }

    /**
     * @param Collection<int, int|string> $projectIds
     *
     * @return array<int, string>
     */
    private function projectNames(Collection $projectIds): array
    {
        /** @var array<int, string> $names */
        $names = Project::query()->whereIn('id', $projectIds->filter()->unique()->values())->pluck('name', 'id')->all();

        return $names;
    }
}
