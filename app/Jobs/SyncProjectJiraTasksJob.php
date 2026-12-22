<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\Jira\SyncProjectJiraTasks;
use App\Enums\JiraSyncStatus;
use App\Enums\QueueConnection;
use App\Enums\QueuePriority;
use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\Project;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncProjectJiraTasksJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private const string UNEXPECTED_FAILURE_MESSAGE = 'The sync failed unexpectedly. Please try again.';

    public int $timeout = 300;

    public function __construct(
        private readonly Organization $organization,
        public readonly int $jiraConnectionId,
        public readonly int $projectId,
    ) {
        $this->onConnection(QueueConnection::LongTimeout->value);
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    public function handle(SyncProjectJiraTasks $syncProjectJiraTasks): void
    {
        $connection = JiraConnection::query()->find($this->jiraConnectionId);
        $project    = Project::query()->find($this->projectId);

        if (!$connection instanceof JiraConnection || !$project instanceof Project) {
            Log::warning('Project Jira sync skipped: JiraConnection or Project not found', [
                'jira_connection_id' => $this->jiraConnectionId,
                'project_id'         => $this->projectId,
            ]);

            // The connection was marked running when this job was queued: release it instead of leaving it locked until it goes stale.
            $connection?->update(['sync_status' => JiraSyncStatus::Idle]);

            return;
        }

        $syncProjectJiraTasks->handle($connection, $project);
    }

    /**
     * Runs in the job's organization explicitly: a job that exceeds its attempts
     * is failed before QueueTenancyBootstrapper initializes tenancy for it.
     */
    public function failed(?Throwable $exception): void
    {
        $this->organization->run(fn() => JiraConnection::query()->whereKey($this->jiraConnectionId)->update([
            'sync_status'     => JiraSyncStatus::Failed->value,
            'last_sync_error' => self::UNEXPECTED_FAILURE_MESSAGE,
        ]));
    }
}
