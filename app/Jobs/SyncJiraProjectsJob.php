<?php

declare(strict_types = 1);

namespace App\Jobs;

use App\Actions\Jira\SyncJiraProjects;
use App\Enums\JiraSyncStatus;
use App\Enums\QueueConnection;
use App\Enums\QueuePriority;
use App\Models\JiraConnection;
use App\Models\Organization;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

class SyncJiraProjectsJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    private const string UNEXPECTED_FAILURE_MESSAGE = 'The sync failed unexpectedly. Please try again.';

    public int $timeout = 300;

    public function __construct(
        private readonly Organization $organization,
        private readonly int $jiraConnectionId,
    ) {
        $this->onConnection(QueueConnection::LongTimeout->value);
        $this->onQueue(QueuePriority::LongTimeout->value);
    }

    public function handle(SyncJiraProjects $syncJiraProjects): void
    {
        $connection = JiraConnection::query()->find($this->jiraConnectionId);

        if (!$connection instanceof JiraConnection) {
            Log::warning('Jira sync skipped: JiraConnection not found', ['jira_connection_id' => $this->jiraConnectionId]);

            return;
        }

        $syncJiraProjects->handle($connection);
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
