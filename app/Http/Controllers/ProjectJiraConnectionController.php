<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Jira\ConnectJiraWithApiToken;
use App\Actions\Jira\DisconnectJiraFromProject;
use App\Actions\Jira\VerifyJiraApiToken;
use App\Exceptions\Jira\JiraConnectionFailed;
use App\Http\Requests\Projects\StoreJiraApiTokenRequest;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProjectJiraConnectionController
{
    use AuthorizesRequests;

    public function store(
        StoreJiraApiTokenRequest $request,
        Project $project,
        VerifyJiraApiToken $verifyJiraApiToken,
        ConnectJiraWithApiToken $connectJiraWithApiToken
    ): RedirectResponse {
        /** @var array{site: string, email: string, api_token: string, project_key: string} $data */
        $data = $request->validated();

        try {
            $jiraProject = $verifyJiraApiToken->handle(
                $data['site'],
                $data['email'],
                $data['api_token'],
                $data['project_key'],
            );

            $this->assertNotLinkedElsewhere($jiraProject['id'], $project);
        } catch (JiraConnectionFailed $exception) {
            report($exception);

            throw ValidationException::withMessages([
                $exception->field => $exception->getMessage(),
            ]);
        }

        $connectJiraWithApiToken->handle($project, $data, $jiraProject, $request->user()->id);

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
