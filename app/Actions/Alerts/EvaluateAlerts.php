<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\AlertAudience;
use App\Enums\AlertNotificationKind;
use App\Enums\AlertType;
use App\Enums\DashboardPeriod;
use App\Enums\TrackingSessionStatus;
use App\Events\AlertNotification as AlertNotificationEvent;
use App\Models\Alert;
use App\Models\AlertNotification;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\AlertCrossing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EvaluateAlerts
{
    private int $dispatched = 0;

    public function __construct(
        private readonly FillAlertMessage $fillMessage,
        private readonly ResolveAlertRecipients $resolveRecipients,
        private readonly MeasureTrackedTime $measureTrackedTime,
    ) {}

    public function handle(): int
    {
        $this->dispatched = 0;

        Alert::query()->active()->get()->each(fn(Alert $alert) => $this->evaluate($alert));

        return $this->dispatched;
    }

    private function evaluate(Alert $alert): void
    {
        [$memberIds, $projectIds] = $this->scope($alert);

        if ($memberIds->isEmpty()) {
            return;
        }

        /** @var Collection<int, User> $members */
        $members = User::query()->whereKey($memberIds)->get()->keyBy('id');

        match ($alert->type) {
            AlertType::Hourly   => $this->evaluateHourly($alert, $memberIds, $projectIds, $members),
            AlertType::Estimate => $this->evaluateEstimate($alert, $memberIds, $projectIds, $members),
            AlertType::Idle     => $this->evaluateIdle($alert, $memberIds, $projectIds, $members),
        };
    }

    /**
     * @param Collection<int, int> $memberIds
     * @param Collection<int, int> $projectIds
     * @param Collection<int, User> $members
     */
    private function evaluateHourly(Alert $alert, Collection $memberIds, Collection $projectIds, Collection $members): void
    {
        $everySeconds = (float) $alert->every_hours * 3600;

        if ($everySeconds <= 0 || $projectIds->isEmpty()) {
            return;
        }

        $totals  = $this->taskTotals($memberIds, $projectIds);
        $taskMap = $this->taskMap($totals->pluck('task_id'));

        foreach ($totals as $row) {
            $task = $taskMap->get((int) $row->task_id);

            if (!$task instanceof Task) {
                continue;
            }

            $current = (int) floor((int) $row->total / $everySeconds);

            if ($current < 1) {
                continue;
            }

            $memberId  = (int) $row->user_id;
            $latestKey = $this->hourlyKey($task, $current, $everySeconds);

            if (!$this->claimCrossing($alert, $memberId, AlertNotificationKind::HoursOnTask, $latestKey, $task->id)) {
                continue;
            }

            $earlierKeys = collect($current > 1 ? range(1, $current - 1) : [])
                ->map(fn(int $multiple): string => $this->hourlyKey($task, $multiple, $everySeconds));

            $this->recordSilently($alert, $memberId, AlertNotificationKind::HoursOnTask, $earlierKeys, $task->id);

            $body = $this->fillMessage->handle($alert, [
                'member'  => (string) $members->get($memberId)->name,
                'task'    => $task->title,
                'project' => (string) $task->project->name,
                'hours'   => (int) round($current * $everySeconds),
            ]);

            $this->dispatch(new AlertCrossing(
                alert: $alert,
                memberId: $memberId,
                kind: AlertNotificationKind::HoursOnTask,
                crossingKey: $latestKey,
                title: $alert->name,
                body: $body,
                taskId: $task->id,
            ));
        }
    }

    private function hourlyKey(Task $task, int $multiple, float $everySeconds): string
    {
        return "t{$task->id}:sec:" . (int) round($multiple * $everySeconds);
    }

    private function estimateKey(Task $task, int $threshold): string
    {
        return "t{$task->id}:th:{$threshold}";
    }

    /**
     * @param Collection<int, int> $memberIds
     * @param Collection<int, int> $projectIds
     * @param Collection<int, User> $members
     */
    private function evaluateEstimate(Alert $alert, Collection $memberIds, Collection $projectIds, Collection $members): void
    {
        if ($projectIds->isEmpty()) {
            return;
        }

        $thresholds = collect($alert->thresholds ?? [])->map(fn(mixed $threshold) => (int) $threshold)->sort()->values();

        if ($thresholds->isEmpty()) {
            return;
        }

        $totals  = $this->taskTotals($memberIds, $projectIds);
        $taskMap = $this->taskMap($totals->pluck('task_id'));

        foreach ($totals as $row) {
            $task = $taskMap->get((int) $row->task_id);

            if (!$task instanceof Task || $task->estimate_seconds === null || $task->estimate_seconds <= 0) {
                continue;
            }

            $percent = (int) $row->total / $task->estimate_seconds * 100;

            $reached = $thresholds->filter(fn(int $threshold): bool => $threshold <= $percent)->values();
            $latest  = $reached->last();

            if ($latest === null) {
                continue;
            }

            $memberId  = (int) $row->user_id;
            $latestKey = $this->estimateKey($task, $latest);

            if (!$this->claimCrossing($alert, $memberId, AlertNotificationKind::TaskEstimate, $latestKey, $task->id)) {
                continue;
            }

            $earlierKeys = $reached->slice(0, -1)->map(fn(int $threshold): string => $this->estimateKey($task, $threshold))->values();

            $this->recordSilently($alert, $memberId, AlertNotificationKind::TaskEstimate, $earlierKeys, $task->id);

            $body = $this->fillMessage->handle($alert, [
                'member'   => (string) $members->get($memberId)->name,
                'task'     => $task->title,
                'project'  => (string) $task->project->name,
                'percent'  => $latest,
                'estimate' => (int) $task->estimate_seconds,
                'tracked'  => (int) $row->total,
            ]);

            $this->dispatch(new AlertCrossing(
                alert: $alert,
                memberId: $memberId,
                kind: AlertNotificationKind::TaskEstimate,
                crossingKey: $latestKey,
                title: $alert->name,
                body: $body,
                taskId: $task->id,
            ));
        }
    }

    /**
     * @param Collection<int, int> $memberIds
     * @param Collection<int, int> $projectIds
     * @param Collection<int, User> $members
     */
    private function evaluateIdle(Alert $alert, Collection $memberIds, Collection $projectIds, Collection $members): void
    {
        $afterSeconds        = (float) $alert->idle_after_hours * 3600;
        $thresholdPercent    = (int) $alert->idle_percent;
        $scopedProjectFilter = $alert->project_ids === [] ? null : $projectIds->all();

        foreach ($memberIds as $memberId) {
            $member = $members->get($memberId);

            if (!$member instanceof User) {
                continue;
            }

            $timezone = $member->resolvedTimezone();
            $today    = CarbonImmutable::now($timezone)->toDateString();
            $window   = DashboardWindowDTO::forDates(DashboardPeriod::Today, $today, $today, $timezone);

            $measured = $this->measureTrackedTime->perPerson([$memberId], $window, $scopedProjectFilter);
            $tracked  = $measured[$memberId]['trackedSeconds'] ?? 0;
            $idle     = $measured[$memberId]['idleSeconds'] ?? 0;

            if ($tracked <= 0 || $tracked < $afterSeconds) {
                continue;
            }

            if ($idle / $tracked * 100 <= $thresholdPercent) {
                continue;
            }

            if (!$this->claimCrossing($alert, $memberId, AlertNotificationKind::IdleTime, "day:{$today}", null)) {
                continue;
            }

            $body = $this->fillMessage->handle($alert, [
                'member'  => (string) $member->name,
                'idle'    => (int) round($idle / $tracked * 100),
                'tracked' => $tracked,
            ]);

            $this->dispatch(new AlertCrossing(
                alert: $alert,
                memberId: $memberId,
                kind: AlertNotificationKind::IdleTime,
                crossingKey: "day:{$today}",
                title: $alert->name,
                body: $body,
            ));
        }
    }

    /**
     * Total tracked time per member and task, combining persisted time entries
     * with the in-progress time of a running session (`unsynced_elapsed_ms`)
     * that has not been folded into a time entry yet, so a crossing is detected
     * live instead of only after the member pauses.
     *
     * @param Collection<int, int> $memberIds
     * @param Collection<int, int> $projectIds
     * @return Collection<int, object{user_id: int, task_id: int, total: int}>
     */
    private function taskTotals(Collection $memberIds, Collection $projectIds): Collection
    {
        /** @var array<string, int> $totals */
        $totals = [];

        $persisted = DB::table('time_entries')
            ->where('organization_id', $this->organization()->id)
            ->whereNull('deleted_at')
            ->whereIn('user_id', $memberIds)
            ->whereIn('project_id', $projectIds)
            ->whereNotNull('task_id')
            ->selectRaw('user_id, task_id, SUM(tracked_seconds) as total')
            ->groupBy('user_id', 'task_id')
            ->get();

        foreach ($persisted as $row) {
            $totals["{$row->user_id}:{$row->task_id}"] = (int) $row->total;
        }

        $live = DB::table('tracking_sessions')
            ->join('tasks', 'tasks.id', '=', 'tracking_sessions.task_id')
            ->where('tracking_sessions.organization_id', $this->organization()->id)
            ->where('tracking_sessions.status', TrackingSessionStatus::Running->value)
            ->whereIn('tracking_sessions.user_id', $memberIds)
            ->whereIn('tasks.project_id', $projectIds)
            ->selectRaw('tracking_sessions.user_id, tracking_sessions.task_id, SUM(tracking_sessions.unsynced_elapsed_ms) as unsynced_ms')
            ->groupBy('tracking_sessions.user_id', 'tracking_sessions.task_id')
            ->get();

        foreach ($live as $row) {
            $key          = "{$row->user_id}:{$row->task_id}";
            $totals[$key] = ($totals[$key] ?? 0) + intdiv((int) $row->unsynced_ms, 1000);
        }

        /** @var Collection<int, object{user_id: int, task_id: int, total: int}> $result */
        $result = collect($totals)->map(function (int $total, string $key): object {
            [$userId, $taskId] = explode(':', $key);

            return (object) ['user_id' => (int) $userId, 'task_id' => (int) $taskId, 'total' => $total];
        })->values();

        return $result;
    }

    /**
     * @param Collection<int, mixed> $taskIds
     * @return Collection<int, Task>
     */
    private function taskMap(Collection $taskIds): Collection
    {
        return Task::query()
            ->with('project')
            ->whereKey($taskIds->map(fn(mixed $id) => (int) $id)->unique())
            ->get()
            ->keyBy('id');
    }

    /** @return array{0: Collection<int, int>, 1: Collection<int, int>} */
    private function scope(Alert $alert): array
    {
        $organization = $this->organization();

        /** @var Collection<int, int> $activeProjectIds */
        $activeProjectIds = Project::query()->active()->pluck('id')->map(fn(mixed $id) => (int) $id);

        $alertProjectIds  = collect($alert->project_ids)->map(fn(mixed $id) => (int) $id);
        $scopedProjectIds = $alertProjectIds->isEmpty()
            ? $activeProjectIds
            : $activeProjectIds->intersect($alertProjectIds)->values();

        if ($scopedProjectIds->isEmpty()) {
            return [collect(), collect()];
        }

        $projectMembers = DB::table('project_user')
            ->where('organization_id', $organization->id)
            ->whereIn('project_id', $scopedProjectIds)
            ->pluck('user_id')
            ->map(fn(mixed $id) => (int) $id)
            ->unique();

        /** @var Collection<int, int> $roleByMember */
        $roleByMember = DB::table('organization_user')
            ->where('organization_id', $organization->id)
            ->whereNull('deactivated_at')
            ->pluck('role_id', 'user_id')
            ->map(fn(mixed $id) => (int) $id);

        $memberIds = $projectMembers->filter(fn(int $userId) => $roleByMember->has($userId));

        $roleIds   = collect($alert->role_ids)->map(fn(mixed $id) => (int) $id);
        $memberSet = collect($alert->member_ids)->map(fn(mixed $id) => (int) $id);

        $memberIds = match ($alert->audience) {
            AlertAudience::Everyone => $memberIds,
            AlertAudience::Teams    => $memberIds->filter(fn(int $userId) => $roleIds->contains($roleByMember->get($userId))),
            AlertAudience::People   => $memberIds->filter(fn(int $userId) => $memberSet->contains($userId)),
        };

        return [$memberIds->values(), $scopedProjectIds->values()];
    }

    private function claimCrossing(Alert $alert, int $memberId, AlertNotificationKind $kind, string $crossingKey, ?int $taskId): bool
    {
        return AlertNotification::query()->firstOrCreate(
            [
                'alert_id'     => $alert->id,
                'user_id'      => $memberId,
                'crossing_key' => $crossingKey,
            ],
            [
                'task_id' => $taskId,
                'kind'    => $kind,
            ],
        )->wasRecentlyCreated;
    }

    /**
     * @param Collection<int, string> $crossingKeys
     */
    private function recordSilently(Alert $alert, int $memberId, AlertNotificationKind $kind, Collection $crossingKeys, ?int $taskId): void
    {
        if ($crossingKeys->isEmpty()) {
            return;
        }

        $now = now();

        $rows = $crossingKeys->map(fn(string $crossingKey): array => [
            'organization_id' => $this->organization()->id,
            'alert_id'        => $alert->id,
            'user_id'         => $memberId,
            'task_id'         => $taskId,
            'kind'            => $kind->value,
            'crossing_key'    => $crossingKey,
            'created_at'      => $now,
            'updated_at'      => $now,
        ])->all();

        AlertNotification::query()->insertOrIgnore($rows);
    }

    private function dispatch(AlertCrossing $crossing): void
    {
        $slug = $this->organization()->slug;

        $this->resolveRecipients->handle($crossing->alert, $crossing->memberId)
            ->each(function (int $recipientId) use ($crossing, $slug): void {
                event(new AlertNotificationEvent(
                    recipientId: $recipientId,
                    id: $crossing->payloadId(),
                    kind: $crossing->kind,
                    title: $crossing->title,
                    body: $crossing->body,
                    organizationSlug: $slug,
                    taskId: $crossing->taskId,
                ));

                $this->dispatched++;
            });
    }

    private function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $organization;
    }
}
