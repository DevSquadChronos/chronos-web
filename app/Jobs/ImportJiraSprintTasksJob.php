<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\Jira\FetchSprintIssues;
use App\Actions\Jira\FindActiveSprint;
use App\Actions\Jira\ImportSprintTasks;
use App\Enums\JiraSyncStatus;
use App\Enums\QueuePriority;
use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Services\Jira\Exceptions\JiraSprintImportFailed;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class ImportJiraSprintTasksJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private const string UNEXPECTED_FAILURE_MESSAGE = 'The sync failed unexpectedly. Please try again.';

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
            } catch (Throwable $exception) {
                report($exception);

                $link->update([
                    'sync_status'     => JiraSyncStatus::Failed->value,
                    'last_synced_at'  => now(),
                    'last_sync_error' => self::UNEXPECTED_FAILURE_MESSAGE,
                ]);

                throw $exception;
            }
        });
    }

    /**
     * Last line of defence against a link left stuck at `running`.
     *
     * Laravel calls this once the job is ultimately marked failed, including on
     * a worker timeout or OOM kill where `handle()` never returned, so it must
     * re-enter tenant context on its own rather than rely on `handle()` state.
     */
    public function failed(?Throwable $exception): void
    {
        $this->organization->run(function (): void {
            $link = ProjectJiraLink::query()->where('project_id', $this->projectId)->first();

            if (!$link instanceof ProjectJiraLink) {
                Log::warning('Jira sprint import failure not recorded: ProjectJiraLink not found', [
                    'project_id' => $this->projectId,
                ]);

                return;
            }

            $link->update([
                'sync_status'     => JiraSyncStatus::Failed->value,
                'last_synced_at'  => now(),
                'last_sync_error' => self::UNEXPECTED_FAILURE_MESSAGE,
            ]);
        });
    }
}
