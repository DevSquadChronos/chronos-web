<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class ImportSprintTasks
{
    /**
     * @param array<int, array{id: string, key: string, title: string, description: ?string, assigneeEmail: ?string}> $issues
     *
     * @return array{imported: int, skipped: int}
     */
    public function handle(Project $project, array $issues): array
    {
        return DB::transaction(function () use ($project, $issues) {
            $imported = 0;
            $skipped  = 0;

            foreach ($issues as $issue) {
                $existed = Task::query()
                    ->where('project_id', $project->id)
                    ->where('jira_issue_id', $issue['id'])
                    ->exists();

                Task::query()->updateOrCreate(
                    ['project_id' => $project->id, 'jira_issue_id' => $issue['id']],
                    [
                        'jira_issue_key'   => $issue['key'],
                        'title'            => $issue['title'],
                        'description'      => $issue['description'],
                        'assigned_user_id' => $this->findAssignee($issue['assigneeEmail'])?->id,
                    ],
                );

                $existed ? $skipped++ : $imported++;
            }

            return ['imported' => $imported, 'skipped' => $skipped];
        });
    }

    private function findAssignee(?string $email): ?User
    {
        if ($email === null) {
            return null;
        }

        return User::query()->whereRaw('lower(email) = ?', [mb_strtolower($email)])->first();
    }
}
