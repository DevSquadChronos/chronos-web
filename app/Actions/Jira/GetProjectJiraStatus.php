<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\ProjectJiraLink;
use App\Services\Jira\Support\JiraSite;

class GetProjectJiraStatus
{
    /** @return array<string, mixed> */
    public function handle(?JiraConnection $connection, ?ProjectJiraLink $link): array
    {
        return [
            'status'        => $link instanceof ProjectJiraLink ? 'connected' : 'not_connected',
            'siteUrl'       => $connection?->site_url,
            'siteHost'      => $connection instanceof JiraConnection ? JiraSite::host($connection->site_url) : null,
            'email'         => $link instanceof ProjectJiraLink ? $connection?->email : null,
            'linkedProject' => $link instanceof ProjectJiraLink ? [
                'id'   => $link->jira_project_id,
                'key'  => $link->jira_project_key,
                'name' => $link->jira_project_name,
            ] : null,
            'connectedAt' => $link?->created_at?->toFormattedDateString(),
            'board'       => $link instanceof ProjectJiraLink && $link->jira_board_id !== null ? [
                'id'   => $link->jira_board_id,
                'name' => $link->jira_board_name,
            ] : null,
            'hoursPerPoint' => $link?->hours_per_point,
            'sync'          => $link instanceof ProjectJiraLink ? [
                'status'       => $link->sync_status,
                'lastSyncedAt' => $link->last_synced_at?->toFormattedDateString(),
                'summary'      => $link->last_sync_summary,
                'error'        => $link->last_sync_error,
            ] : null,
        ];
    }
}
