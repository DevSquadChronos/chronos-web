<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Concerns\ResolvesCurrentOrganization;
use App\Enums\JiraSyncStatus;
use App\Jobs\ImportJiraSprintTasksJob;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class ProjectJiraSprintImportController
{
    use AuthorizesRequests;
    use ResolvesCurrentOrganization;

    public function store(Project $project): RedirectResponse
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
}
