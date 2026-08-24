<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Services\Jira\Data\JiraCredentials;
use App\Services\Jira\Data\JiraProject;
use Illuminate\Support\Facades\DB;

class ConnectJiraWithApiToken
{
    public function handle(
        Project $project,
        JiraCredentials $credentials,
        JiraProject $jiraProject,
        int $userId
    ): ProjectJiraLink {
        return DB::transaction(function () use ($project, $credentials, $jiraProject, $userId) {
            $connection = JiraConnection::query()->first() ?? new JiraConnection();

            $connection->fill([
                'connected_by_user_id' => $userId,
                'site_url'             => $credentials->siteUrl(),
                'email'                => $credentials->email,
                'api_token'            => $credentials->apiToken,
            ]);

            $connection->save();

            return ProjectJiraLink::updateOrCreate(
                ['project_id' => $project->id],
                [
                    'jira_connection_id' => $connection->id,
                    'jira_project_id'    => $jiraProject->id,
                    'jira_project_key'   => $jiraProject->key,
                    'jira_project_name'  => $jiraProject->name,
                    'linked_by_user_id'  => $userId,
                ],
            );
        });
    }
}
