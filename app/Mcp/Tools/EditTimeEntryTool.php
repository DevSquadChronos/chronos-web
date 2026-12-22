<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Actions\TimeEntries\CountScreenshotsOutsideEntry;
use App\Actions\TimeEntries\UpdateTimeEntry;
use App\Actions\TimeEntries\ValidateEntryWindow;
use App\DTO\TimeEntries\TimeSubjectDTO;
use App\Exceptions\Mcp\ToolRequestRefused;
use App\Mcp\Tools\Concerns\LimitsActions;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Rules\Iso8601Instant;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use Throwable;

#[Name('edit-time-entry')]
#[Description('Changes the start, end or task of one of the signed-in user\'s own finished work time entries, with the same rules as Edit Time in Chronos: a reason is required, the entry cannot end in the future, must stay on the day it starts, and cannot overlap other entries. A running entry must be paused first, and time off (PTO) cannot be changed here. The change is recorded in the entry\'s edit history. Get entry_id and version from list-time-entries.')]
#[IsDestructive]
class EditTimeEntryTool extends Tool
{
    use LimitsActions;

    /**
     * @throws Throwable
     */
    public function handle(
        Request $request,
        ValidateEntryWindow $validateEntryWindow,
        UpdateTimeEntry $updateTimeEntry,
        CountScreenshotsOutsideEntry $countScreenshotsOutsideEntry,
    ): ResponseFactory {
        $instant = new Iso8601Instant();

        $request->validate([
            'entry_id'   => ['required', 'integer', 'min:1'],
            'started_at' => ['required', $instant],
            'ended_at'   => ['required', $instant],
            'reason'     => ['required', 'string', 'max:500'],
            'version'    => ['required', 'string'],
            'project_id' => ['nullable', 'integer', 'min:1'],
            'task_id'    => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var User $user */
        $user   = $request->user();
        $reason = trim((string) $request->get('reason'));

        try {
            $entry                = $this->editableEntry($request, $user);
            [$projectId, $taskId] = $this->projectAndTask($request, $entry);
            $startedAt            = CarbonImmutable::parse((string) $request->get('started_at'))->utc();
            $endedAt              = CarbonImmutable::parse((string) $request->get('ended_at'))->utc();

            $this->ensureWindowFits($validateEntryWindow, $user, $entry, $startedAt, $endedAt, $projectId, $taskId);

            throw_if($this->tooManyActions($user), ToolRequestRefused::class, $this->tooManyActionsMessage());
        } catch (ToolRequestRefused $refusal) {
            return Response::make(Response::error($refusal->getMessage()));
        }

        $entry = $updateTimeEntry->handle($entry, $user, [
            'started_at'     => $startedAt,
            'ended_at'       => $endedAt,
            'project_id'     => $projectId,
            'task_id'        => $taskId,
            'new_task_title' => null,
            'reason'         => $reason,
        ]);

        $timezone  = $user->resolvedTimezone();
        $uncovered = $countScreenshotsOutsideEntry->handle($entry);

        return Response::structured([
            'message' => $uncovered === 0
                ? 'Saved. The change shows on Edit Time in Chronos with the reason.'
                : "Saved. The change shows on Edit Time in Chronos with the reason. {$uncovered} screenshot(s) now fall outside this entry.",
            'screenshotsOutsideEntry' => $uncovered,
            'entry'                   => [
                'id'             => $entry->id,
                'projectId'      => $entry->project_id,
                'taskId'         => $entry->task_id,
                'startedAt'      => $entry->started_at->copy()->setTimezone($timezone)->toRfc3339String(true),
                'endedAt'        => $entry->ended_at?->copy()->setTimezone($timezone)->toRfc3339String(true),
                'trackedSeconds' => $entry->tracked_seconds,
                'version'        => $entry->updated_at?->toIso8601ZuluString('millisecond'),
            ],
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'entry_id'   => $schema->integer()->description('The entry to change, from list-time-entries.')->required(),
            'started_at' => $schema->string()->format('date-time')->description('New start, as an ISO 8601 date-time with offset (for example 2026-12-01T10:00:00-03:00). Send the current start to keep it.')->required(),
            'ended_at'   => $schema->string()->format('date-time')->description('New end, as an ISO 8601 date-time with offset. Send the current end to keep it.')->required(),
            'reason'     => $schema->string()->description('Why the time is changed, in the person\'s words (at most 500 characters). It is shown in the edit history.')->required(),
            'version'    => $schema->string()->description('The entry version from list-time-entries, so a change made elsewhere is not overwritten.')->required(),
            'project_id' => $schema->integer()->description('Move the entry to this project. Give task_id with it.'),
            'task_id'    => $schema->integer()->description('Move the entry to this task (from list-my-tasks). Defaults to the current task.'),
        ];
    }

    /**
     * The user's own entry, refused when it changed since it was listed, is still running, or is time off.
     *
     * @throws ToolRequestRefused|Throwable
     */
    private function editableEntry(Request $request, User $user): TimeEntry
    {
        $entry = TimeEntry::query()->where('user_id', $user->id)->find((int) $request->get('entry_id'));

        throw_unless($entry instanceof TimeEntry, ToolRequestRefused::class, 'No entry with this id in the user\'s own time. Use list-time-entries to find it.');
        throw_if($entry->updated_at?->toIso8601ZuluString('millisecond') !== (string) $request->get('version'), ToolRequestRefused::class, 'This entry changed since it was listed. Call list-time-entries again and use the new version.');
        throw_if($entry->isRunning(), ToolRequestRefused::class, 'This entry is still running. Pause the timer first, then edit it.');
        throw_if($entry->isPto(), ToolRequestRefused::class, 'This entry is time off (PTO), which cannot be changed through the assistant. Ask the person to change it on Edit Time in Chronos.');

        return $entry;
    }

    /**
     * The project and task the entry ends up on: unchanged by default, or the
     * task asked for and its project. A project without a task, or a task that
     * does not exist, is refused.
     *
     * @return array{0: int, 1: int}
     *
     * @throws ToolRequestRefused|Throwable
     */
    private function projectAndTask(Request $request, TimeEntry $entry): array
    {
        $projectId = blank($request->get('project_id')) ? null : (int) $request->get('project_id');
        $taskId    = blank($request->get('task_id')) ? null : (int) $request->get('task_id');

        if (is_null($taskId)) {
            throw_unless(is_null($projectId), ToolRequestRefused::class, 'Pass task_id together with project_id, or task_id alone.');

            return [$entry->project_id ?? 0, (int) $entry->task_id];
        }

        $projectId ??= (int) Task::query()->whereKey($taskId)->value('project_id');

        throw_if($projectId === 0, ToolRequestRefused::class, 'No task with this id. Use list-my-tasks to find it.');

        return [$projectId, $taskId];
    }

    /**
     * Applies the Edit Time rules to the new window, on the day the entry starts in the user's timezone.
     *
     * @throws ToolRequestRefused
     * @throws Throwable
     */
    private function ensureWindowFits(
        ValidateEntryWindow $validateEntryWindow,
        User $user,
        TimeEntry $entry,
        CarbonImmutable $startedAt,
        CarbonImmutable $endedAt,
        int $projectId,
        int $taskId,
    ): void {
        $dayStart = $entry->started_at->copy()->setTimezone($user->resolvedTimezone())->startOfDay()->toImmutable();

        $errors = $validateEntryWindow->handle(TimeSubjectDTO::self($user), [
            'started_at' => $startedAt,
            'ended_at'   => $endedAt,
            'day'        => ['from' => $dayStart->utc(), 'to' => $dayStart->addDay()->utc()],
            'project_id' => $projectId,
            'task_id'    => $taskId,
            'overwrite'  => false,
        ], $entry, nameProjects: false);

        throw_if($errors !== [], ToolRequestRefused::class, implode(' ', $errors));
    }
}
