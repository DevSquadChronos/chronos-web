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
        $link = ProjectJiraLink::query()->where('project_id', $project->id)->first();

        if (!$link instanceof ProjectJiraLink) {
            return false;
        }

        $connectionPurged = DB::transaction(function () use ($link): bool {
            $connectionId = $link->jira_connection_id;

            $link->delete();

            $orphaned = ProjectJiraLink::query()
                ->where('jira_connection_id', $connectionId)
                ->doesntExist();

            if ($orphaned) {
                JiraConnection::query()->whereKey($connectionId)->delete();
            }

            return $orphaned;
        });

        Log::info('Jira disconnected from project', [
            'project_id'             => $project->id,
            'jira_project_key'       => $link->jira_project_key,
            'jira_connection_purged' => $connectionPurged,
            'user_id'                => $userId,
        ]);

        return true;
    }
}
