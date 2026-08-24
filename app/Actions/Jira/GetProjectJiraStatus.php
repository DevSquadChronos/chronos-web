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
        ];
    }
}
