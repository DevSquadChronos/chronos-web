<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\JiraProject;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/**
 * @return array{owner: User, organization: Organization, project: Project}
 */
function projectWithJiraAutomation(): array
{
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function (): Project {
        $project    = Project::factory()->create();
        $connection = JiraConnection::factory()->synced()->create(['site' => 'acme.atlassian.net']);
        JiraProject::factory()->for($connection)->linkedTo($project)->create(['key' => 'OPS']);
        JiraProject::factory()->for($connection)->linkedTo($project)->create(['key' => 'KAN']);
        JiraProject::factory()->for($connection)->create(['key' => 'OTHER']);

        return $project;
    });

    return ['owner' => $owner, 'organization' => $organization, 'project' => $project];
}

function jiraAutomationProjectUrl(Organization $organization, Project $project): string
{
    return route('projects.show', ['organization' => $organization->slug, 'project' => $project->id]);
}

test('a project manager gets the link, the automation settings of each linked Jira project and the backfill query', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = projectWithJiraAutomation();

    actingAs($owner)
        ->get(jiraAutomationProjectUrl($organization, $project))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('jiraAutomation.startUrl', url("/{$organization->slug}/jira/start/{{issue.key}}"))
            ->where('jiraAutomation.jiraProjects', [
                ['key' => 'KAN', 'automationUrl' => 'https://acme.atlassian.net/jira/software/projects/KAN/settings/automation'],
                ['key' => 'OPS', 'automationUrl' => 'https://acme.atlassian.net/jira/software/projects/OPS/settings/automation'],
            ])
            ->where('jiraAutomation.backfillJql', 'project in (KAN, OPS) AND statusCategory != Done AND issuetype != Epic ORDER BY created DESC'));
});

test('the guide follows the syncJira policy', function (): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = projectWithJiraAutomation();

    Gate::before(fn(User $user, string $ability) => $ability === 'syncJira' ? false : null);

    actingAs($owner)
        ->get(jiraAutomationProjectUrl($organization, $project))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('canSyncJira', false)->where('jiraAutomation', null));
});

test('a member who cannot manage projects never reaches the guide', function (): void {
    ['organization' => $organization, 'project' => $project] = projectWithJiraAutomation();

    $member = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($member, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    actingAs($member)->get(jiraAutomationProjectUrl($organization, $project))->assertForbidden();
});

test('the guide is not offered', function (string $scenario): void {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = projectWithJiraAutomation();

    $organization->run(function () use ($scenario, $project): void {
        match ($scenario) {
            'archived'      => $project->archive(),
            'unlinked'      => JiraProject::query()->update(['project_id' => null]),
            'no connection' => JiraConnection::query()->delete(),
        };
    });

    actingAs($owner)
        ->get(jiraAutomationProjectUrl($organization, $project))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('jiraAutomation', null));
})->with([
    'on an archived project'                 => 'archived',
    'on a project not linked to Jira'        => 'unlinked',
    'when the organization has no Jira link' => 'no connection',
]);
