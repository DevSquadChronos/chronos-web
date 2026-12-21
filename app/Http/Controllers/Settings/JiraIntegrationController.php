<?php

declare(strict_types = 1);

namespace App\Http\Controllers\Settings;

use App\Actions\Jira\ConnectJira;
use App\Actions\Jira\LinkJiraProject;
use App\Actions\Jira\StartJiraSync;
use App\Actions\Jira\SyncLinkedJiraTasks;
use App\Http\Requests\Settings\ConnectJiraRequest;
use App\Http\Requests\Settings\LinkJiraProjectRequest;
use App\Http\Requests\Settings\UpdateJiraRateRequest;
use App\Http\Resources\JiraConnectionResource;
use App\Http\Resources\JiraProjectResource;
use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

class JiraIntegrationController
{
    use AuthorizesRequests;

    private const string OAUTH_SESSION_KEY = 'jira_oauth';

    public function show(): Response
    {
        $this->authorizedOrganization();

        $connection = JiraConnection::query()->with('connectedBy')->first();

        return Inertia::render('organization-settings/jira-integration', [
            'jira'         => $connection === null ? null : new JiraConnectionResource($connection)->resolve(),
            'jiraProjects' => JiraProjectResource::collection(
                $connection?->jiraProjects()->orderByRaw('project_id is null desc')->orderBy('name')->get(['id', 'project_id', 'key', 'name', 'is_new', 'hours_per_point']) ?? [],
            )->resolve(),
            'chronosProjects' => $connection === null ? [] : Project::query()
                ->withoutCalendar()
                ->orderBy('name')
                ->get(['id', 'name', 'archived_at'])
                ->map(fn(Project $project): array => ['id' => $project->id, 'name' => $project->name, 'archived' => $project->isArchived()])
                ->values()
                ->all(),
        ]);
    }

    public function connect(ConnectJiraRequest $request, JiraService $jira): SymfonyResponse
    {
        /** @var Organization $organization */
        $organization = tenant();
        $state        = Str::random(40);

        $request->session()->put(self::OAUTH_SESSION_KEY, [
            'state'        => $state,
            'organization' => $organization->slug,
            'user_id'      => $request->user()->id,
            'site'         => $request->validated('site'),
        ]);

        return Inertia::location($jira->authorizationUrl($state));
    }

    public function callback(Request $request, ConnectJira $connectJira, StartJiraSync $startJiraSync): RedirectResponse
    {
        $organization = $this->authorizedOrganization();
        $redirect     = to_route('integrations.jira.show', ['organization' => $organization->slug]);
        $oauth        = $request->session()->pull(self::OAUTH_SESSION_KEY);

        /** @var User $user */
        $user = $request->user();

        if (!$this->isPendingConnect($oauth, $request, $organization, $user)) {
            return $this->failed($redirect, JiraConnectionFailed::authorizationFailed()->getMessage());
        }

        $failure = $this->connectAndSync($request, $user, $organization, $oauth['site'], $connectJira, $startJiraSync);

        return is_null($failure) ? $redirect : $this->failed($redirect, $failure);
    }

    public function sync(StartJiraSync $startJiraSync): RedirectResponse
    {
        $organization = $this->authorizedOrganization();

        $startJiraSync->handle(JiraConnection::query()->firstOrFail());

        return to_route('integrations.jira.show', ['organization' => $organization->slug]);
    }

    public function link(LinkJiraProjectRequest $request, JiraProject $jiraProject, LinkJiraProject $linkJiraProject): RedirectResponse
    {
        $project = $request->project();

        $linkJiraProject->handle($jiraProject, $project);

        Inertia::flash('toast', ['type' => 'success', 'message' => $project instanceof Project
            ? __(':key linked to :project', ['key' => $jiraProject->key, 'project' => $project->name])
            : __(':key unlinked', ['key' => $jiraProject->key]),
        ]);

        return back();
    }

    public function updateRate(UpdateJiraRateRequest $request, JiraProject $jiraProject, SyncLinkedJiraTasks $syncLinkedJiraTasks): RedirectResponse
    {
        $jiraProject->update(['hours_per_point' => $request->hoursPerPoint()]);

        $syncLinkedJiraTasks->handle($jiraProject->jiraConnection, [$jiraProject->id]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Hours per story point updated.')]);

        return back();
    }

    public function destroy(): RedirectResponse
    {
        $organization = $this->authorizedOrganization();

        JiraConnection::query()->firstOrFail()->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Jira disconnected')]);

        return to_route('integrations.jira.show', ['organization' => $organization->slug]);
    }

    /**
     * Connects the site and starts the first sync. Returns the message to show when the member canceled on Jira or
     * the connection failed, null once connected.
     */
    private function connectAndSync(Request $request, User $user, Organization $organization, string $site, ConnectJira $connectJira, StartJiraSync $startJiraSync): ?string
    {
        if ($request->query->has('error')) {
            return __('Jira was not connected.');
        }

        try {
            $connection = $connectJira->handle($user, $site, (string) $request->query('code'));
        } catch (JiraConnectionFailed $exception) {
            Log::warning('Jira connect failed', [
                'organization_id' => $organization->id,
                'site'            => $site,
                'error'           => $exception->getMessage(),
            ]);

            return $exception->getMessage();
        }

        $startJiraSync->handle($connection);

        return null;
    }

    private function authorizedOrganization(): Organization
    {
        /** @var Organization $organization */
        $organization = tenant();

        $this->authorize('manageIntegrations', $organization);

        return $organization;
    }

    /** @phpstan-assert-if-true array{state: string, organization: string, user_id: int, site: string} $oauth */
    private function isPendingConnect(mixed $oauth, Request $request, Organization $organization, User $user): bool
    {
        $state = $request->query('state');

        return is_array($oauth)
            && is_string($oauth['state'] ?? null)
            && is_string($oauth['site'] ?? null)
            && is_string($state)
            && hash_equals($oauth['state'], $state)
            && ($oauth['organization'] ?? null) === $organization->slug
            && ($oauth['user_id'] ?? null) === $user->id;
    }

    private function failed(RedirectResponse $redirect, string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return $redirect;
    }
}
