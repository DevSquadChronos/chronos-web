<?php

declare(strict_types = 1);

namespace App\Actions\Alerts;

use App\Actions\Dashboard\MeasureTrackedTime;
use App\DTO\Dashboard\DashboardWindowDTO;
use App\Enums\AlertAudience;
use App\Enums\AlertNotificationKind;
use App\Enums\AlertType;
use App\Enums\DashboardPeriod;
use App\Enums\Language;
use App\Enums\TrackingSessionStatus;
use App\Events\AlertNotification as AlertNotificationEvent;
use App\Models\Alert;
use App\Models\AlertNotification;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectUser;
use App\Models\Task;
use App\Models\User;
use App\Support\AlertCrossing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EvaluateAlerts
{
    /** Limits the desktop app enforces on the alert payload. */
    private const int MAX_TITLE_LENGTH = 256;

    private const int MAX_BODY_LENGTH = 1024;

    private int $dispatched = 0;

    /** @var array<int, Language> Recipient languages already read during this run. */
    private array $languages = [];

    public function __construct(
        private readonly FillAlertMessage $fillMessage,
        private readonly ResolveAlertRecipients $resolveRecipients,
        private readonly MeasureTrackedTime $measureTrackedTime,
    ) {}

    public function handle(): int
    {
        $this->dispatched = 0;
        $this->languages  = [];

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

        foreach ($members as $member) {
            $this->languages[$member->id] = $member->language;
        }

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

            $context = [
                'member'  => (string) $members->get($memberId)->name,
                'task'    => $task->title,
                'project' => (string) $task->project->name,
                'hours'   => (int) round($current * $everySeconds),
            ];

            $this->dispatch(new AlertCrossing(
                alert: $alert,
                memberId: $memberId,
                kind: AlertNotificationKind::HoursOnTask,
                crossingKey: $latestKey,
                context: $context,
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

            $context = [
                'member'   => (string) $members->get($memberId)->name,
                'task'     => $task->title,
                'project'  => (string) $task->project->name,
                'percent'  => $latest,
                'estimate' => (int) $task->estimate_seconds,
                'tracked'  => (int) $row->total,
            ];

            $this->dispatch(new AlertCrossing(
                alert: $alert,
                memberId: $memberId,
                kind: AlertNotificationKind::TaskEstimate,
                crossingKey: $latestKey,
                context: $context,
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

        $timezone = tenant()->resolvedTimezone();
        $today    = CarbonImmutable::now($timezone)->toDateString();
        $window   = DashboardWindowDTO::forDates(DashboardPeriod::Today, $today, $today, $timezone);

        foreach ($memberIds as $memberId) {
            $member = $members->get($memberId);

            if (!$member instanceof User) {
                continue;
            }

            $measured = $this->measureTrackedTime->perPerson([$memberId], $window, $scopedProjectFilter, withPto: false);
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

            $context = [
                'member'  => (string) $member->name,
                'idle'    => (int) round($idle / $tracked * 100),
                'tracked' => $tracked,
            ];

            $this->dispatch(new AlertCrossing(
                alert: $alert,
                memberId: $memberId,
                kind: AlertNotificationKind::IdleTime,
                crossingKey: "day:{$today}",
                context: $context,
            ));
        }
    }

    /**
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

        $projectMembers = ProjectUser::query()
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
        $slug       = $this->organization()->slug;
        $recipients = $this->resolveRecipients->handle($crossing->alert, $crossing->memberId);

        $this->rememberLanguages($recipients);

        $recipients->each(function (int $recipientId) use ($crossing, $slug): void {
            $language = $this->languages[$recipientId] ?? Language::default();

            event(new AlertNotificationEvent(
                recipientId: $recipientId,
                id: $crossing->payloadId($language),
                kind: $crossing->kind,
                title: Str::limit($crossing->alert->nameFor($language), self::MAX_TITLE_LENGTH, ''),
                body: Str::limit($this->fillMessage->handle($crossing->alert, $crossing->context, $language), self::MAX_BODY_LENGTH, ''),
                organizationSlug: $slug,
                taskId: $crossing->taskId,
            ));

            $this->dispatched++;
        });
    }

    /**
     * Reads only the languages not seen yet, so a run queries a recipient once however many alerts reach them.
     *
     * @param Collection<int, int> $userIds
     */
    private function rememberLanguages(Collection $userIds): void
    {
        $missing = $userIds->reject(fn(int $userId): bool => isset($this->languages[$userId]));

        if ($missing->isEmpty()) {
            return;
        }

        foreach (User::query()->whereKey($missing)->get(['id', 'language']) as $user) {
            $this->languages[$user->id] = $user->language;
        }
    }

    private function organization(): Organization
    {
        /** @var Organization $organization */
        $organization = tenant();

        return $organization;
    }
}
