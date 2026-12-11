<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

use App\DTO\Reports\EstimateTaskDTO;
use App\DTO\Reports\ReportQueryDTO;
use App\Enums\EstimateAccuracy;
use App\Enums\EstimateGroup;
use Illuminate\Support\Collection;

class BuildEstimatesReport
{
    public const int SECONDS_PER_POINT = 7200;

    private const int ON_PLAN_TOLERANCE = 15;

    public function __construct(private readonly BuildEstimateTaskRows $buildEstimateTaskRows) {}

    /**
     * @return array{group: string, rows: array<int, array<string, mixed>>, total: array<string, int|float>, unpointedCount: int}
     */
    public function handle(ReportQueryDTO $query, EstimateGroup $group): array
    {
        [$pointed, $unpointed] = $this->buildEstimateTaskRows->handle($query)
            ->partition(fn(EstimateTaskDTO $task) => $task->isPointed())->all();

        $estimated = $this->estimatedSeconds($pointed);
        $tracked   = (int) $pointed->sum('trackedSeconds');

        return [
            'group' => $group->value,
            'rows'  => $this->groups($pointed, $group)->values()->all(),
            'total' => [
                'taskCount'         => $pointed->count(),
                'points'            => $this->points($pointed),
                'estimatedSeconds'  => $estimated,
                'trackedSeconds'    => $tracked,
                'differenceSeconds' => $tracked - $estimated,
                'percentOfEstimate' => $estimated > 0 ? (int) round($tracked / $estimated * 100) : 0,
            ],
            'unpointedCount' => $unpointed->count(),
        ];
    }

    /**
     * @param Collection<int, EstimateTaskDTO> $tasks
     *
     * @return Collection<array-key, array<string, mixed>>
     */
    private function groups(Collection $tasks, EstimateGroup $group): Collection
    {
        if ($group === EstimateGroup::Task) {
            return $tasks->map(fn(EstimateTaskDTO $task) => $this->row($task->key, $task->name, collect([$task]), $task));
        }

        $keyOf = fn(EstimateTaskDTO $task) => (string) ($group === EstimateGroup::Sprint ? $task->sprintId : $task->epicKey);

        return $tasks
            ->groupBy($keyOf)
            ->map(function (Collection $groupTasks, string $key) use ($group) {
                $first = $groupTasks->firstOrFail();
                $label = match ($group) {
                    EstimateGroup::Sprint => $key === '' ? __('No sprint') : (string) $first->sprintName,
                    default               => $key === '' ? __('No epic') : (string) $first->epicName,
                };

                return [
                    ...$this->row($key, $label, $groupTasks),
                    'sortBy' => $group === EstimateGroup::Sprint ? (string) $first->sprintStartedAt : mb_strtolower($label),
                ];
            })
            ->sort(function (array $firstRow, array $secondRow) {
                if (($firstRow['key'] === '') !== ($secondRow['key'] === '')) {
                    return $firstRow['key'] === '' ? 1 : -1;
                }

                return [$firstRow['sortBy'], $firstRow['label']] <=> [$secondRow['sortBy'], $secondRow['label']];
            })
            ->map(fn(array $row) => array_diff_key($row, ['sortBy' => true]));
    }

    /**
     * @param Collection<int, EstimateTaskDTO> $tasks
     *
     * @return array<string, mixed>
     */
    private function row(string $key, string $label, Collection $tasks, ?EstimateTaskDTO $task = null): array
    {
        $estimated = $this->estimatedSeconds($tasks);
        $tracked   = (int) $tasks->sum('trackedSeconds');
        $deviation = (int) round(($tracked / $estimated - 1) * 100);

        return [
            'key'               => $key,
            'label'             => $label,
            'taskKey'           => $task?->key,
            'project'           => $task instanceof EstimateTaskDTO ? ['id' => $task->projectId, 'name' => $task->projectName] : null,
            'taskCount'         => $tasks->count(),
            'points'            => $this->points($tasks),
            'estimatedSeconds'  => $estimated,
            'trackedSeconds'    => $tracked,
            'differenceSeconds' => $tracked - $estimated,
            'deviation'         => $deviation,
            'accuracy'          => (match (true) {
                abs($deviation) <= self::ON_PLAN_TOLERANCE => EstimateAccuracy::OnPlan,
                $deviation > 0                             => EstimateAccuracy::Over,
                default                                    => EstimateAccuracy::Under,
            })->value,
        ];
    }

    /** @param Collection<int, EstimateTaskDTO> $tasks */
    private function estimatedSeconds(Collection $tasks): int
    {
        return (int) round($tasks->sum('estimatePoints') * self::SECONDS_PER_POINT);
    }

    /** @param Collection<int, EstimateTaskDTO> $tasks */
    private function points(Collection $tasks): float | int
    {
        $points = (float) $tasks->sum('estimatePoints');

        return floor($points) === $points ? (int) $points : $points;
    }
}
