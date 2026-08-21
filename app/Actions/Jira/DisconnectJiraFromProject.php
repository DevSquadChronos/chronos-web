<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class DisconnectJiraFromProject
{
    public function handle(Project $project, int $userId): bool
    {
        $disconnected = DB::transaction(
            /** @return array{jira_project_key: string, connection_purged: bool}|null */
            function () use ($project): ?array {
                $link = ProjectJiraLink::query()
                    ->where('project_id', $project->id)
                    ->lockForUpdate()
                    ->first();

                if (!$link instanceof ProjectJiraLink) {
                    return null;
                }

                $connectionId = $link->jira_connection_id;

                $link->delete();

                $orphaned = ProjectJiraLink::query()
                    ->where('jira_connection_id', $connectionId)
                    ->doesntExist();

                if ($orphaned) {
                    JiraConnection::query()->whereKey($connectionId)->delete();
                }

                return [
                    'jira_project_key'  => $link->jira_project_key,
                    'connection_purged' => $orphaned,
                ];
            }
        );

        if ($disconnected === null) {
            return false;
        }

        Log::info('Jira disconnected from project', [
            'project_id'             => $project->id,
            'jira_project_key'       => $disconnected['jira_project_key'],
            'jira_connection_purged' => $disconnected['connection_purged'],
            'user_id'                => $userId,
        ]);

        return true;
    }
}
