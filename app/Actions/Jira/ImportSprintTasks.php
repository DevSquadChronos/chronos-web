<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Jira\Data\JiraIssue;
use Illuminate\Support\Facades\DB;

class ImportSprintTasks
{
    /**
     * @param array<int, JiraIssue> $issues
     *
     * @return array{imported: int, skipped: int}
     */
    public function handle(Project $project, array $issues, ?float $hoursPerPoint = null): array
    {
        $memberIdsByEmail = $this->memberIdsByEmail($project);

        return DB::transaction(function () use ($project, $issues, $memberIdsByEmail, $hoursPerPoint) {
            $imported = 0;
            $skipped  = 0;

            foreach ($issues as $issue) {
                $existed = Task::query()
                    ->where('project_id', $project->id)
                    ->where('jira_issue_id', $issue->id)
                    ->exists();

                $task = Task::query()->updateOrCreate(
                    ['project_id' => $project->id, 'jira_issue_id' => $issue->id],
                    [
                        'jira_issue_key'       => $issue->key,
                        'title'                => $issue->title,
                        'description'          => $issue->description,
                        'story_points'         => $issue->storyPoints,
                        'estimate_seconds'     => $this->resolveEstimateSeconds($issue, $hoursPerPoint),
                        'requested_by_user_id' => $this->resolveMemberId($memberIdsByEmail, $issue->reporterEmail),
                    ],
                );

                $assigneeId = $this->resolveMemberId($memberIdsByEmail, $issue->assigneeEmail);

                $task->syncAssignees($assigneeId !== null ? [$assigneeId] : []);

                $existed ? $skipped++ : $imported++;
            }

            return ['imported' => $imported, 'skipped' => $skipped];
        });
    }

    /**
     * The task estimate in seconds. Jira's time-based original estimate wins when
     * set; otherwise the issue's story points are converted using the project's
     * hours-per-point rate, falling back to the configured default (1 point = 2
     * hours), since point-based teams never fill the time estimate.
     */
    private function resolveEstimateSeconds(JiraIssue $issue, ?float $hoursPerPoint): ?int
    {
        if ($issue->estimateSeconds !== null) {
            return $issue->estimateSeconds;
        }

        if ($issue->storyPoints === null) {
            return null;
        }

        $hoursPerPoint ??= (float) config('jira.hours_per_point');

        return (int) round($issue->storyPoints * $hoursPerPoint * 3600);
    }

    /**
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
    private function resolveMemberId(array $memberIdsByEmail, ?string $email): ?int
    {
        if ($email === null) {
            return null;
        }

        return $memberIdsByEmail[mb_strtolower($email)] ?? null;
    }
}
