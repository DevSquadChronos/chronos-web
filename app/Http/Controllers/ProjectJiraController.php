<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Jira\ConnectJiraWithApiToken;
use App\Actions\Jira\SelectJiraBoard;
use App\Actions\Jira\VerifyJiraApiToken;
use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\JiraSyncStatus;
use App\Exceptions\Jira\JiraConnectionFailed;
use App\Http\Requests\Projects\StoreJiraApiTokenRequest;
use App\Http\Requests\Projects\StoreJiraBoardRequest;
use App\Jobs\ImportJiraSprintTasksJob;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProjectJiraController
{
    use AuthorizesRequests;
    use ResolvesCurrentOrganization;

    public function connect(
        StoreJiraApiTokenRequest $request,
        Project $project,
        VerifyJiraApiToken $verifyJiraApiToken,
        ConnectJiraWithApiToken $connectJiraWithApiToken
    ): RedirectResponse {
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

    public function selectBoard(StoreJiraBoardRequest $request, Project $project, SelectJiraBoard $selectJiraBoard): RedirectResponse
    {
        $data = $request->validated();

        $link = ProjectJiraLink::query()->where('project_id', $project->id)->firstOrFail();

        $selectJiraBoard->handle($link, $data['board_id'], $data['board_name']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Jira board selected.')]);

        return back();
    }

    public function startSprintImport(Project $project): RedirectResponse
    {
        $this->authorize('manageIntegrations', $project);

        $link = ProjectJiraLink::query()->where('project_id', $project->id)->first();

        if (!$link instanceof ProjectJiraLink || $link->jira_board_id === null) {
            throw ValidationException::withMessages([
                'sync' => __('Select a Jira board before syncing the sprint.'),
            ]);
        }

        if ($link->isSyncRunning() && !$link->hasStaleRunningSync()) {
            throw ValidationException::withMessages([
                'sync' => __('A sync is already running for this project.'),
            ]);
        }

        $organization = $this->currentOrganization();

        if (!$organization instanceof Organization) {
            $link->update([
                'sync_status'     => JiraSyncStatus::Failed->value,
                'last_sync_error' => __('Could not resolve the current organization; sync was not started.'),
            ]);

            return back();
        }

        $link->update(['sync_status' => JiraSyncStatus::Running->value, 'last_sync_error' => null]);

        ImportJiraSprintTasksJob::dispatch($organization, $project->id);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Sprint sync started.')]);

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
