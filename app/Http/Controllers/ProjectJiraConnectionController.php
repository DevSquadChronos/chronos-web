<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Jira\ConnectJiraWithApiToken;
use App\Exceptions\Jira\JiraConnectionFailed;
use App\Http\Requests\Projects\StoreJiraApiTokenRequest;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Services\Jira\JiraService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProjectJiraConnectionController
{
    public function store(
        StoreJiraApiTokenRequest $request,
        Project $project,
        JiraService $jira,
        ConnectJiraWithApiToken $connectJiraWithApiToken
    ): RedirectResponse {
        /** @var array{site: string, email: string, api_token: string, project_key: string} $data */
        $data = $request->validated();

        try {
            $jiraProject = $jira->fetchProject(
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
