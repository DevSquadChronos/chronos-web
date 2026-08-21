<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Jira\GetProjectJiraStatus;
use App\Actions\Jira\ListJiraBoards;
use App\Exceptions\Jira\JiraConnectionFailed;
use App\Http\Resources\ProjectResource;
use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProjectSettingsController
{
    use AuthorizesRequests;

    public function edit(
        Request $request,
        Project $project,
        GetProjectJiraStatus $getProjectJiraStatus,
        ListJiraBoards $listJiraBoards
    ): Response {
        $this->authorize('view', $project);

        $connection = JiraConnection::query()->first();
        $link       = ProjectJiraLink::query()->where('project_id', $project->id)->first();

        $boards = [];

        if ($connection instanceof JiraConnection && $link instanceof ProjectJiraLink) {
            try {
                $boards = $listJiraBoards->handle($connection, $link);
            } catch (JiraConnectionFailed) {
                $boards = [];
            }
        }

        return Inertia::render('projects/settings', [
            'project'               => new ProjectResource($project)->resolve(),
            'jira'                  => $getProjectJiraStatus->handle($connection, $link),
            'jiraBoards'            => $boards,
            'canManageIntegrations' => $request->user()->can('manageIntegrations', $project),
        ]);
    }
}
