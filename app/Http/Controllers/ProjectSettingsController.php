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

        return Inertia::render('projects/settings', [
            'project' => new ProjectResource($project)->resolve(),
            'jira'    => $getProjectJiraStatus->handle($connection, $link),
            /**
             * A closure keeps the live Jira call out of the `only: ['jira']`
             * polling requests the settings page makes while a sync runs:
             * Inertia filters partial props before resolving their values.
             */
            'jiraBoards'            => fn(): array => $this->resolveBoards($listJiraBoards, $connection, $link),
            'canManageIntegrations' => $request->user()->can('manageIntegrations', $project),
        ]);
    }

    /** @return array<int, array{id: string, name: string}> */
    private function resolveBoards(
        ListJiraBoards $listJiraBoards,
        ?JiraConnection $connection,
        ?ProjectJiraLink $link,
    ): array {
        if (!$connection instanceof JiraConnection || !$link instanceof ProjectJiraLink) {
            return [];
        }

        try {
            return $listJiraBoards->handle($connection, $link);
        } catch (JiraConnectionFailed $exception) {
            report($exception);

            return [];
        }
    }
}
