<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Jira\StartJiraSync;
use App\Http\Requests\Projects\SyncProjectJiraRequest;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Project;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProjectJiraSyncController
{
    public function __invoke(SyncProjectJiraRequest $request, Project $project, StartJiraSync $startJiraSync): RedirectResponse
    {
        $connection = JiraConnection::query()->first();

        if (!$connection instanceof JiraConnection) {
            return $this->failed(__('Jira is not connected.'));
        }

        if (!JiraProject::query()->where('project_id', $project->id)->exists()) {
            return $this->failed(__('This project is not linked to a Jira project.'));
        }

        $startJiraSync->handle($connection, $project);

        return back();
    }

    private function failed(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return back();
    }
}
