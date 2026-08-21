<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\ProjectJiraLink;
use App\Support\JiraApi;

class GetProjectJiraStatus
{
    /**
     * The Jira integration state of a single project, as the settings page needs
     * it. Credentials are never part of this payload.
     *
     * @return array<string, mixed>
     */
    public function handle(?JiraConnection $connection, ?ProjectJiraLink $link): array
    {
        return [
            'status'        => $link === null ? 'not_connected' : 'connected',
            'siteUrl'       => $connection?->site_url,
            'siteHost'      => $connection === null ? null : JiraApi::siteHost($connection->site_url),
            'email'         => $connection?->email,
            'linkedProject' => $link === null ? null : [
                'id'   => $link->jira_project_id,
                'key'  => $link->jira_project_key,
                'name' => $link->jira_project_name,
            ],
            'connectedAt' => $link?->created_at?->toFormattedDateString(),
        ];
    }
}
