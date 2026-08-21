<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\Jira\FetchSprintIssues;
use App\Actions\Jira\FindActiveSprint;
use App\Actions\Jira\ImportSprintTasks;
use App\Enums\JiraSyncStatus;
use App\Enums\QueuePriority;
use App\Exceptions\Jira\JiraSprintImportFailed;
use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;

class ImportJiraSprintTasksJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public function __construct(
        private readonly Organization $organization,
        private readonly int $projectId,
    ) {
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    public function handle(
        FindActiveSprint $findActiveSprint,
        FetchSprintIssues $fetchSprintIssues,
        ImportSprintTasks $importSprintTasks,
    ): void {
        $this->organization->run(function () use ($findActiveSprint, $fetchSprintIssues, $importSprintTasks) {
            $link = ProjectJiraLink::query()->where('project_id', $this->projectId)->first();

            if (!$link instanceof ProjectJiraLink) {
                Log::warning('Jira sprint import skipped: ProjectJiraLink not found', ['project_id' => $this->projectId]);

                return;
            }

            $connection = JiraConnection::query()->find($link->jira_connection_id);

            if (!$connection instanceof JiraConnection) {
                Log::warning('Jira sprint import skipped: JiraConnection not found', [
                    'project_id'         => $this->projectId,
                    'jira_connection_id' => $link->jira_connection_id,
                ]);

                return;
            }

            try {
                $sprint  = $findActiveSprint->handle($connection, $link);
                $issues  = $fetchSprintIssues->handle($connection, $sprint['id']);
                $project = Project::query()->findOrFail($this->projectId);
                $summary = $importSprintTasks->handle($project, $issues);

                $link->update([
                    'sync_status'       => JiraSyncStatus::Completed->value,
                    'last_synced_at'    => now(),
                    'last_sync_summary' => $summary,
                    'last_sync_error'   => null,
                ]);
            } catch (JiraSprintImportFailed $exception) {
                report($exception);

                $link->update([
                    'sync_status'     => JiraSyncStatus::Failed->value,
                    'last_synced_at'  => now(),
                    'last_sync_error' => $exception->getMessage(),
                ]);
            }
        });
    }
}
