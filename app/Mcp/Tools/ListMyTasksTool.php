<?php

declare(strict_types = 1);

namespace App\Mcp\Tools;

use App\Builders\TasksBuilder;
use App\Models\Task;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\JsonSchema\Types\Type;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list-my-tasks')]
#[Description('Lists the tasks the signed-in user can start a timer on, the same list the desktop app shows, with their ids. Use it to find the task_id for start-timer. Returns at most 100 tasks; when hasMore is true, narrow the list with search or project_id.')]
#[IsReadOnly]
class ListMyTasksTool extends Tool
{
    private const int LIMIT = 100;

    public function handle(Request $request): ResponseFactory
    {
        $request->validate([
            'search'     => ['nullable', 'string', 'max:255'],
            'project_id' => ['nullable', 'integer', 'min:1'],
        ]);

        /** @var User $user */
        $user   = $request->user();
        $search = trim((string) $request->get('search', ''));

        $tasks = Task::query()
            ->inLiveProjectsForMember($user->id)
            ->when($search !== '', fn(TasksBuilder $query) => $query->where(fn(TasksBuilder $query) => $query
                ->where('tasks.title', 'like', '%' . addcslashes($search, '%_\\') . '%')
                ->orWhere('tasks.jira_issue_key', $search)))
            ->when($request->get('project_id'), fn(TasksBuilder $query, mixed $projectId) => $query->where('tasks.project_id', (int) $projectId))
            ->limit(self::LIMIT + 1)
            ->get()
            ->map(fn(Task $task): array => [
                'id'           => $task->id,
                'title'        => $task->title,
                'jiraIssueKey' => $task->jira_issue_key,
                'projectId'    => $task->project_id,
                'projectName'  => $task->getAttribute('project_name'),
            ])
            ->all();

        return Response::structured([
            'tasks'   => array_slice($tasks, 0, self::LIMIT),
            'hasMore' => count($tasks) > self::LIMIT,
        ]);
    }

    /** @return array<string, Type> */
    public function schema(JsonSchema $schema): array
    {
        return [
            'search'     => $schema->string()->description('Part of the task title, or its exact Jira key.'),
            'project_id' => $schema->integer()->description('Only tasks of this project, from list-projects.'),
        ];
    }
}
