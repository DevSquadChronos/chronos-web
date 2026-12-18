<?php

declare(strict_types = 1);

namespace App\Http\Controllers;

use App\Actions\Jira\ResolveJiraStartTask;
use App\Enums\JiraStartLinkFailure;
use App\Models\Organization;
use App\Models\Task;
use App\Models\User;
use App\Services\Jira\JiraService;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class JiraStartLinkController
{
    /**
     * Target of the "Start Chronos timer" link a Jira automation adds to each work item: makes sure the member's task exists,
     * then hands the desktop app its start link. A page with the reason, and its status, when there is no task to start.
     */
    public function __invoke(Request $request, string $key, ResolveJiraStartTask $resolveJiraStartTask): Response
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Organization $organization */
        $organization = tenant();

        $result = preg_match(JiraService::ISSUE_KEY_PATTERN, $key) === 1
            ? $resolveJiraStartTask->handle($user, $key)
            : JiraStartLinkFailure::NotFound;
        $task    = $result instanceof Task ? $result : null;
        $failure = $result instanceof JiraStartLinkFailure ? $result : null;

        return Inertia::render('jira/start', [
            'issueKey'    => $key,
            'taskTitle'   => $task?->title,
            'projectName' => $task?->getAttribute('project_name'),
            'callbackUrl' => $task instanceof Task ? $this->callbackUrl($organization, $task) : null,
            'failure'     => $failure?->value,
        ])->toResponse($request)->setStatusCode($failure?->status() ?? Response::HTTP_OK);
    }

    private function callbackUrl(Organization $organization, Task $task): string
    {
        return config()->string('services.chronos_app.start_uri') . '?' . http_build_query(['org' => $organization->slug, 'task' => $task->id]);
    }
}
