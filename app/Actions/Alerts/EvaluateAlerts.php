<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\AlertAudience;
use App\Enums\AlertNotificationKind;
use App\Enums\AlertType;
use App\Enums\DashboardPeriod;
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

/**
 * Evaluates the current organization's active alerts against tracked time,
 * recording each crossing once and broadcasting it to the resolved recipients.
 * Runs inside an initialized tenancy (the command wraps it in $organization->run()).
 */
class EvaluateAlerts
{
    private int $dispatched = 0;

    public function __construct(
        private readonly FillAlertMessage $fillMessage,
        private readonly ResolveAlertRecipients $resolveRecipients,
        private readonly MeasureTrackedTime $measureTrackedTime,
    ) {}

    /** @return int The number of notification events dispatched. */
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

            for ($multiple = 1; $multiple <= $current; $multiple++) {
                $body = $this->fillMessage->handle($alert, [
                    'member'  => (string) $members->get((int) $row->user_id)->name,
                    'task'    => $task->title,
                    'project' => (string) $task->project->name,
                    'hours'   => (int) round($multiple * $everySeconds),
                ]);

                $this->emit(new AlertCrossing(
                    alert: $alert,
                    memberId: (int) $row->user_id,
                    kind: AlertNotificationKind::HoursOnTask,
                    crossingKey: "t{$task->id}:mult:{$multiple}",
                    title: $alert->name,
                    body: $body,
                    taskId: $task->id,
                ));
            }
        }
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

            foreach ($thresholds as $threshold) {
                if ($threshold > $percent) {
                    continue;
                }

                $body = $this->fillMessage->handle($alert, [
                    'member'   => (string) $members->get((int) $row->user_id)->name,
                    'task'     => $task->title,
                    'project'  => (string) $task->project->name,
                    'percent'  => $threshold,
                    'estimate' => (int) $task->estimate_seconds,
                    'tracked'  => (int) $row->total,
                ]);

                $this->emit(new AlertCrossing(
                    alert: $alert,
                    memberId: (int) $row->user_id,
                    kind: AlertNotificationKind::TaskEstimate,
                    crossingKey: "t{$task->id}:th:{$threshold}",
                    title: $alert->name,
                    body: $body,
                    taskId: $task->id,
                ));
            }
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

            $body = $this->fillMessage->handle($alert, [
                'member'  => (string) $member->name,
                'idle'    => $idle,
                'tracked' => $tracked,
            ]);

            $this->emit(new AlertCrossing(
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
     * Per (member, task) tracked totals, scoped to the alert's members and projects.
     *
     * @param Collection<int, int> $memberIds
     * @param Collection<int, int> $projectIds
     * @return Collection<int, object{user_id: int, task_id: int, total: int|string}>
     */
    private function taskTotals(Collection $memberIds, Collection $projectIds): Collection
    {
        /** @var Collection<int, object{user_id: int, task_id: int, total: int|string}> $totals */
        $totals = DB::table('time_entries')
            ->where('organization_id', $this->organization()->id)
            ->whereNull('deleted_at')
            ->whereIn('user_id', $memberIds)
            ->whereIn('project_id', $projectIds)
            ->whereNotNull('task_id')
            ->selectRaw('user_id, task_id, SUM(tracked_seconds) as total')
            ->groupBy('user_id', 'task_id')
            ->get();

        return $totals;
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

    /**
     * The alert's in-scope member ids and project ids.
     *
     * @return array{0: Collection<int, int>, 1: Collection<int, int>}
     */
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

    private function emit(AlertCrossing $crossing): void
    {
        $record = AlertNotification::query()->firstOrCreate(
            [
                'alert_id'     => $crossing->alert->id,
                'user_id'      => $crossing->memberId,
                'crossing_key' => $crossing->crossingKey,
            ],
            [
                'task_id' => $crossing->taskId,
                'kind'    => $crossing->kind,
            ],
        );

        if (!$record->wasRecentlyCreated) {
            return;
        }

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
