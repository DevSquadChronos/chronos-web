<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Models\Project;
use App\Models\Task;
use App\Models\TrackingSession;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-timer')]
#[Description('Tells whether the signed-in user\'s Chronos timer is running or paused, and on which task it last ran. status is "running", "paused" or "none" (no timer yet). The desktop app reports the timer as it runs, so a change made a moment ago may not show yet. lastReportedAt is when it last reported; if it is long ago (more than about 15 minutes) while status is running, the desktop app may be closed.')]
#[IsReadOnly]
class GetTimerTool extends Tool
{
    public function handle(Request $request): ResponseFactory
    {
        /** @var User $user */
        $user = $request->user();

        $timezone = $user->resolvedTimezone();
        $session  = TrackingSession::query()->activeFor($user->id)->first(['id', 'task_id', 'started_at', 'duration_seconds', 'unsynced_elapsed_ms', 'status', 'updated_at']);

        if (!$session instanceof TrackingSession) {
            return Response::structured([
                'status'         => 'none',
                'isRunning'      => false,
                'task'           => null,
                'project'        => null,
                'sessionStarted' => null,
                'trackedSeconds' => 0,
                'lastReportedAt' => null,
                'timezone'       => $timezone,
            ]);
        }

        $task    = Task::query()->find($session->task_id, ['id', 'title', 'project_id']);
        $project = $task instanceof Task ? Project::query()->find($task->project_id, ['id', 'name']) : null;

        return Response::structured([
            'status'         => $session->status->value,
            'isRunning'      => $session->status->isRunning(),
            'task'           => $task instanceof Task ? ['id' => $task->id, 'title' => $task->title] : null,
            'project'        => $project instanceof Project ? ['id' => $project->id, 'name' => $project->name] : null,
            'sessionStarted' => $session->started_at->copy()->setTimezone($timezone)->toIso8601String(),
            'trackedSeconds' => $session->totalTrackedSeconds(),
            'lastReportedAt' => $session->updated_at?->copy()->setTimezone($timezone)->toIso8601String(),
            'timezone'       => $timezone,
        ]);
    }
}
