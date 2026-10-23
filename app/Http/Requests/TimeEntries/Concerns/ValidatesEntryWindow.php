<?php

declare(strict_types = 1);

namespace App\Http\Requests\TimeEntries\Concerns;

use App\Builders\TasksBuilder;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Rules\Iso8601Instant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Validator;

trait ValidatesEntryWindow
{
    /** @return array<string, array<int, mixed>> */
    protected function entryRules(): array
    {
        $instant = new Iso8601Instant();

        return [
            'date'           => ['required', 'date_format:Y-m-d'],
            'started_at'     => ['required', $instant],
            'ended_at'       => ['required', $instant],
            'project_id'     => ['required', 'integer', 'min:1'],
            'task_id'        => ['nullable', 'integer', 'min:1'],
            'new_task_title' => ['nullable', 'string', 'max:255', 'prohibits:task_id'],
            'reason'         => ['required', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'started_at'     => __('start time'),
            'ended_at'       => __('end time'),
            'project_id'     => __('project'),
            'task_id'        => __('task'),
            'new_task_title' => __('one-off task name'),
            'reason'         => __('reason'),
        ];
    }

    public function startedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('started_at')->toString())->utc();
    }

    public function endedAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('ended_at')->toString())->utc();
    }

    /** @return array{from: CarbonImmutable, to: CarbonImmutable} */
    public function window(): array
    {
        $from = CarbonImmutable::createFromFormat(
            'Y-m-d H:i:s',
            $this->string('date')->toString() . ' 00:00:00',
            $this->subjectMember()->resolvedTimezone(),
        );

        return [
            'from' => $from->utc(),
            'to'   => $from->addDay()->utc(),
        ];
    }

    protected function validateRange(Validator $validator, ?TimeEntry $ignoring = null): void
    {
        $startedAt = $this->startedAt();
        $endedAt   = $this->endedAt();

        if ($endedAt->lessThanOrEqualTo($startedAt)) {
            $validator->errors()->add('ended_at', __('The end time must be after the start time.'));

            return;
        }

        if ($endedAt->isFuture()) {
            $validator->errors()->add('ended_at', __('An entry cannot end in the future.'));

            return;
        }

        $window = $this->window();

        if ($startedAt->lessThan($window['from']) || $endedAt->greaterThan($window['to'])) {
            $validator->errors()->add('ended_at', __('An entry must stay inside the day being edited. Split it instead.'));

            return;
        }

        $this->validateNoOverlap($validator, $startedAt, $endedAt, $ignoring);
    }

    protected function validateProjectAndTask(Validator $validator): void
    {
        $projectId = $this->integer('project_id');

        $allowedProjectIds = $this->subject()->projectIds;

        $belongsToMember = Project::query()
            ->whereKey($projectId)
            ->whereNull('archived_at')
            ->whereIn('id', DB::table('project_user')->where('organization_id', tenant()?->getTenantKey())->where('user_id', $this->subjectMember()->id)->select('project_id'))
            ->when($allowedProjectIds !== null, fn($query) => $query->whereIn('id', $allowedProjectIds ?? []))
            ->exists();

        if (!$belongsToMember) {
            $validator->errors()->add('project_id', $this->subject()->isSelf
                ? __('Pick a project you are assigned to.')
                : __('Pick a project this member is assigned to.'));

            return;
        }

        $taskId = $this->integer('task_id');

        if ($taskId === 0) {
            return;
        }

        $timeEntry = $this->route('timeEntry');

        $taskBelongsToProject = Task::query()
            ->whereKey($taskId)
            ->where('project_id', $projectId)
            ->when(
                $timeEntry instanceof TimeEntry && $timeEntry->task_id === $taskId,
                fn(TasksBuilder $query) => $query->where('is_ad_hoc', false),
                fn(TasksBuilder $query) => $query->offered(),
            )
            ->exists();

        if (!$taskBelongsToProject) {
            $validator->errors()->add('task_id', __('Pick a task that belongs to the selected project.'));
        }
    }

    private function validateNoOverlap(
        Validator $validator,
        CarbonImmutable $startedAt,
        CarbonImmutable $endedAt,
        ?TimeEntry $ignoring,
    ): void {
        $overlapping = TimeEntry::query()
            ->where('user_id', $this->subjectMember()->id)
            ->when($ignoring instanceof TimeEntry, fn($query) => $query->whereKeyNot($ignoring->id))
            ->overlapping($startedAt, $endedAt)
            ->exists();

        if ($overlapping) {
            $validator->errors()->add('started_at', $this->subject()->isSelf
                ? __('This range overlaps another entry of yours.')
                : __('This range overlaps another entry of this member.'));
        }
    }
}
