<?php

declare(strict_types = 1);

use App\Models\JiraConnection;
use App\Models\Project;
use App\Models\ProjectJiraLink;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;

use function Pest\Laravel\actingAs;

function selectBoardUrl(string $organizationSlug, int $projectId): string
{
    return route('projects.jira.board.store', [
        'organization' => $organizationSlug,
        'project'      => $projectId,
    ]);
}

test('a user with ManageProjects selects a board for the linked Jira project', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $project = $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create(['connected_by_user_id' => $owner->id]);
        $project    = Project::factory()->create();

        ProjectJiraLink::factory()->create([
            'project_id'         => $project->id,
            'jira_connection_id' => $connection->id,
            'linked_by_user_id'  => $owner->id,
        ]);

        return $project;
    });

    actingAs($owner)
        ->post(selectBoardUrl($organization->slug, $project->id), [
            'board_id'   => '1785',
            'board_name' => 'HSP board',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $organization->run(function () use ($project) {
        $link = ProjectJiraLink::query()->where('project_id', $project->id)->sole();

        expect($link->jira_board_id)->toBe('1785')
            ->and($link->jira_board_name)->toBe('HSP board');
    });
});

test('a user without ManageProjects cannot select a board', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $viewer = User::factory()->create(['current_organization_id' => $organization->id]);
    $organization->users()->attach($viewer, ['role_id' => $organization->roleIdFor(DefaultOrganizationRoles::MEMBER)]);

    $project = $organization->run(fn() => Project::factory()->create());

    actingAs($viewer)
        ->post(selectBoardUrl($organization->slug, $project->id), [
            'board_id'   => '1785',
            'board_name' => 'HSP board',
        ])
        ->assertForbidden();
});
