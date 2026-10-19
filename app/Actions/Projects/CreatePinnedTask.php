<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Models\Project;
use App\Models\Task;
use App\Models\TaskPin;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Creates a custom task on behalf of a member and pins it to their plan for the given day,
 * all or nothing.
 */
class CreatePinnedTask
{
    public function __construct(private readonly CreateProjectTask $createProjectTask) {}

    public function handle(Project $project, User $member, string $title, ?string $description, bool $assignToMe, string $today): Task
    {
        return DB::transaction(function () use ($project, $member, $title, $description, $assignToMe, $today): Task {
            $task = $this->createProjectTask->handle($project, [
                'title'                => $title,
                'description'          => $description,
                'requested_by_user_id' => $member->id,
                'assignee_ids'         => $assignToMe ? [$member->id] : [],
            ]);

            TaskPin::query()->create([
                'user_id'   => $member->id,
                'task_id'   => $task->id,
                'pinned_on' => $today,
            ]);

            return $task;
        });
    }
}
