<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Project;
use Illuminate\Support\Facades\DB;

class LinkJiraProject
{
    public function __construct(private readonly SyncLinkedJiraTasks $syncLinkedJiraTasks) {}

    public function handle(JiraProject $jiraProject, ?Project $project): void
    {
        DB::transaction(function () use ($jiraProject, $project): void {
            $connection = JiraConnection::query()->lockForUpdate()->findOrFail($jiraProject->jira_connection_id);

            $jiraProject->project_id = $project?->id;

            if ($project instanceof Project) {
                $jiraProject->is_new = false;
            }

            $jiraProject->save();

            $this->syncLinkedJiraTasks->handle($connection);
        });
    }
}
