<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Jira\ConnectJiraWithApiToken;
use App\Actions\Jira\DisconnectJiraFromProject;
use App\Actions\Jira\GetProjectJiraStatus;
use App\Actions\Jira\ListJiraBoards;
use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\JiraSyncStatus;
use App\Http\Requests\Projects\StoreJiraApiTokenRequest;
use App\Http\Requests\Projects\StoreJiraBoardRequest;
use App\Http\Requests\Projects\UpdateJiraRateRequest;
use App\Http\Resources\ProjectResource;
use App\Jobs\ImportJiraSprintTasksJob;
use App\Models\JiraConnection;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Services\Jira\Data\JiraBoard;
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
    use ResolvesCurrentOrganization;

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
            'project'               => new ProjectResource($project)->resolve(),
            'jira'                  => $getProjectJiraStatus->handle($connection, $link),
            'jiraBoards'            => fn(): array => $this->resolveBoards($listJiraBoards, $connection, $link),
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

    public function selectBoard(StoreJiraBoardRequest $request, Project $project): RedirectResponse
    {
        $data = $request->validated();

        $link = ProjectJiraLink::query()->where('project_id', $project->id)->firstOrFail();

        $link->update([
            'jira_board_id'   => $data['board_id'],
            'jira_board_name' => $data['board_name'],
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Jira board selected.')]);

        return back();
    }

    public function updateRate(UpdateJiraRateRequest $request, Project $project): RedirectResponse
    {
        $link = ProjectJiraLink::query()->where('project_id', $project->id)->firstOrFail();

        $link->update(['hours_per_point' => $request->validated()['hours_per_point'] ?? null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Hours per story point updated.')]);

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

    /** @return array<int, JiraBoard> */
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
