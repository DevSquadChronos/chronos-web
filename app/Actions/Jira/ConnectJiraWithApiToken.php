<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Support\JiraApi;
use Illuminate\Support\Facades\DB;

class ConnectJiraWithApiToken
{
    /**
     * Stores the credentials and links the project in one step: with a typed
     * project key there is nothing left for the user to pick afterwards. An
     * organization holds at most one connection, so reconnecting replaces the
     * credentials on the existing row instead of adding a second one.
     *
     * @param array{site: string, email: string, api_token: string} $credentials
     * @param array{id: string, key: string, name: string} $jiraProject
     */
    public function handle(
        Project $project,
        array $credentials,
        array $jiraProject,
        int $userId
    ): ProjectJiraLink {
        return DB::transaction(function () use ($project, $credentials, $jiraProject, $userId) {
            $connection = JiraConnection::query()->first() ?? new JiraConnection();

            $connection->fill([
                'connected_by_user_id' => $userId,
                'site_url'             => JiraApi::siteUrl($credentials['site']),
                'email'                => $credentials['email'],
                'api_token'            => $credentials['api_token'],
            ]);

            $connection->save();

            return ProjectJiraLink::updateOrCreate(
                ['project_id' => $project->id],
                [
                    'jira_connection_id' => $connection->id,
                    'jira_project_id'    => $jiraProject['id'],
                    'jira_project_key'   => $jiraProject['key'],
                    'jira_project_name'  => $jiraProject['name'],
                    'linked_by_user_id'  => $userId,
                ],
            );
        });
    }
}
