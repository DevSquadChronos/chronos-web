<?php

declare(strict_types = 1);

namespace App\Builders;

use App\Models\Project;
use App\Models\Task;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Task>
 */
class TasksBuilder extends Builder
{
    public function inProjectsForMember(int $userId): self
    {
        return $this
            ->join('projects', 'projects.id', '=', 'tasks.project_id')
            ->join('project_user', 'project_user.project_id', '=', 'projects.id')
            ->where('project_user.user_id', $userId);
    }

    public function inLiveProjectsForMember(int $userId): self
    {
        return $this
            ->inProjectsForMember($userId)
            ->whereNull('projects.archived_at')
            ->orderBy('projects.name')
            ->orderBy('tasks.title')
            ->select(['tasks.id', 'tasks.title', 'tasks.project_id', 'projects.name as project_name']);
    }

    public function forProjectTasksListing(Project $project): self
    {
        return $this
            ->forProject($project)
            ->orderByDesc('created_at')
            ->orderByDesc('id');
    }
}
