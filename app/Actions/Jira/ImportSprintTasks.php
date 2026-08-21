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
        $memberIdsByEmail = $this->memberIdsByEmail($project);

        return DB::transaction(function () use ($project, $issues, $memberIdsByEmail) {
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
                        'assigned_user_id' => $this->resolveAssigneeId($memberIdsByEmail, $issue['assigneeEmail']),
                    ],
                );

                $existed ? $skipped++ : $imported++;
            }

            return ['imported' => $imported, 'skipped' => $skipped];
        });
    }

    /**
     * Build a lowercase-email to user-id map of the project's members.
     *
     * `project_user` lives on the tenant connection while `users` is central,
     * so the lookup is two queries instead of a cross-connection join.
     *
     * @return array<string, int>
     */
    private function memberIdsByEmail(Project $project): array
    {
        $memberIds = DB::table('project_user')->where('project_id', $project->id)->pluck('user_id');

        if ($memberIds->isEmpty()) {
            return [];
        }

        return User::query()
            ->whereIn('id', $memberIds)
            ->pluck('id', 'email')
            ->mapWithKeys(fn(int $id, string $email): array => [mb_strtolower($email) => $id])
            ->all();
    }

    /** @param array<string, int> $memberIdsByEmail */
    private function resolveAssigneeId(array $memberIdsByEmail, ?string $email): ?int
    {
        if ($email === null) {
            return null;
        }

        return $memberIdsByEmail[mb_strtolower($email)] ?? null;
    }
}
