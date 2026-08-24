<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Jira\ConnectJiraWithApiToken;
use App\Actions\Jira\DisconnectJiraFromProject;
use App\Actions\Jira\GetProjectJiraStatus;
use App\Http\Requests\Projects\StoreJiraApiTokenRequest;
use App\Http\Resources\ProjectResource;
use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Services\Jira\Data\JiraCredentials;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ProjectJiraController
{
    use AuthorizesRequests;

    public function edit(Request $request, Project $project, GetProjectJiraStatus $getProjectJiraStatus): Response
    {
        $this->authorize('view', $project);

        $connection = JiraConnection::query()->first();
        $link       = ProjectJiraLink::query()->where('project_id', $project->id)->first();

        return Inertia::render('projects/settings', [
            'project'               => new ProjectResource($project)->resolve(),
            'jira'                  => $getProjectJiraStatus->handle($connection, $link),
            'canManageIntegrations' => $request->user()->can('manageIntegrations', $project),
        ]);
    }

    public function store(
        StoreJiraApiTokenRequest $request,
        Project $project,
        JiraService $jira,
        ConnectJiraWithApiToken $connectJiraWithApiToken
    ): RedirectResponse {
        /** @var array{site: string, email: string, api_token: string, project_key: string} $data */
        $data        = $request->validated();
        $credentials = JiraCredentials::fromValidated($data);

        try {
            $jiraProject = $jira->fetchProject($credentials, $data['project_key']);

            $this->assertNotLinkedElsewhere($jiraProject->id, $project);
        } catch (JiraConnectionFailed $exception) {
            report($exception);

            throw ValidationException::withMessages([
                $exception->field => $exception->getMessage(),
            ]);
        }

        $connectJiraWithApiToken->handle($project, $credentials, $jiraProject, $request->user()->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Jira project connected.')]);

        return back();
    }

    public function destroy(
        Request $request,
        Project $project,
        DisconnectJiraFromProject $disconnectJiraFromProject
    ): RedirectResponse {
        $this->authorize('manageIntegrations', $project);

        if ($disconnectJiraFromProject->handle($project, $request->user()->id)) {
            Inertia::flash('toast', ['type' => 'success', 'message' => __('Jira project disconnected.')]);
        }

        return back();
    }

    /** @throws JiraConnectionFailed */
    private function assertNotLinkedElsewhere(string $jiraProjectId, Project $project): void
    {
        $taken = ProjectJiraLink::query()
            ->where('jira_project_id', $jiraProjectId)
            ->where('project_id', '!=', $project->id)
            ->exists();

        if ($taken) {
            throw JiraConnectionFailed::projectAlreadyLinked();
        }
    }
}
