<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Jira\SelectJiraBoard;
use App\Http\Requests\Projects\StoreJiraBoardRequest;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class ProjectJiraBoardController
{
    public function store(StoreJiraBoardRequest $request, Project $project, SelectJiraBoard $selectJiraBoard): RedirectResponse
    {
        /** @var array{board_id: string, board_name: string} $data */
        $data = $request->validated();

        $link = ProjectJiraLink::query()->where('project_id', $project->id)->firstOrFail();

        $selectJiraBoard->handle($link, $data['board_id'], $data['board_name']);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Jira board selected.')]);

        return back();
    }
}
