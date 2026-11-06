<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Enums\JiraSyncStatus;
use App\Jobs\SyncJiraProjectsJob;
use App\Models\JiraConnection;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Builder;

class StartJiraSync
{
    public function handle(JiraConnection $connection): bool
    {
        $started = JiraConnection::query()
            ->whereKey($connection->id)
            ->where(fn(Builder $query) => $query
                ->where('sync_status', '!=', JiraSyncStatus::Running->value)
                ->orWhere('updated_at', '<', now()->subSeconds(JiraConnection::STALE_SYNC_AFTER_SECONDS)))
            ->update([
                'sync_status'     => JiraSyncStatus::Running->value,
                'last_sync_error' => null,
                'updated_at'      => now(),
            ]) === 1;

        if ($started) {
            /** @var Organization $organization */
            $organization = tenant();

            SyncJiraProjectsJob::dispatch($organization, $connection->id);
        }

        return $started;
    }
}
