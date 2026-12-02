<?php

declare(strict_types = 1);

namespace App\Actions\Projects;

use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Project;
use Illuminate\Support\Collection;

class GetProjectJiraSync
{
    /**
     * The sync state the Project page polls while a sync runs: two small queries, no tab counts. Null when the
     * organization has not connected Jira or the project is not linked to a Jira project.
     *
     * @return array{syncStatus: string, lastSyncedAt: ?string}|null
     */
    public function handle(Project $project): ?array
    {
        $connection = JiraConnection::query()->select(['id', 'organization_id', 'sync_status', 'updated_at'])->first();

        if (!$connection instanceof JiraConnection) {
            return null;
        }

        $linkedProjects = JiraProject::query()->where('project_id', $project->id)->get(['id', 'last_synced_at']);

        if ($linkedProjects->isEmpty()) {
            return null;
        }

        return [
            'syncStatus'   => $connection->hasStaleRunningSync() ? JiraSyncStatus::Idle->value : $connection->sync_status->value,
            'lastSyncedAt' => $this->lastSyncedAt($linkedProjects),
        ];
    }

    /**
     * The oldest sync of the linked Jira projects, so the page never claims more than was synced. Null as soon as one never synced.
     *
     * @param Collection<int, JiraProject> $linkedProjects
     */
    private function lastSyncedAt(Collection $linkedProjects): ?string
    {
        if ($linkedProjects->contains(fn(JiraProject $jiraProject) => $jiraProject->last_synced_at === null)) {
            return null;
        }

        return $linkedProjects->min('last_synced_at')?->toIso8601ZuluString();
    }
}
