<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;

/** @return array<int, array<int, string|null>> */
function teamExportRows(TestResponse $response): array
{
    $stream = fopen('php://memory', 'r+');
    fwrite($stream, $response->streamedContent());
    rewind($stream);

    $rows = [];

    while (($row = fgetcsv($stream, null, ',', '"', '')) !== false) {
        $rows[] = $row;
    }

    fclose($stream);

    return $rows;
}

function teamExportLead(): User
{
    return teamLead(['name' => 'Olivia Lead', 'timezone' => 'America/Sao_Paulo']);
}

function teamExportLocal(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'America/Sao_Paulo');
}

function teamExportProject(Organization $organization, string $name): Project
{
    return $organization->run(fn() => Project::factory()->create(['name' => $name]));
}

function teamExportPerson(Organization $organization, string $name, string $role = DefaultOrganizationRoles::MEMBER): User
{
    $person = activeMemberOf($organization, $role);
    $person->update(['name' => $name, 'timezone' => 'America/Sao_Paulo', 'current_organization_id' => $organization->id]);

    return $person;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('the export downloads a private csv named after the window', function (): void {
    $lead = teamExportLead();

    leadEveryProject($lead);

    $response = actingAs($lead)->get(teamDashboardExportUrl($lead->currentOrganization, ['period' => '7d']));

    $response->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('text/csv; charset=UTF-8')
        ->and($response->headers->get('Content-Disposition'))->toMatch('/^attachment; filename="?chronos-team-time-2026-10-01-2026-10-07\.csv"?$/')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Cache-Control'))->toContain('private');
});

test('rows list closed entries by person then start, in the viewer local time, adding up to the summary', function (): void {
    $lead         = teamExportLead();
    $organization = $lead->currentOrganization;
    $bruno        = teamExportPerson($organization, 'Bruno Busy');
    $project      = teamExportProject($organization, 'DevSquad Chronos');
    $task         = $organization->run(fn() => Task::factory()->create(['project_id' => $project->id, 'title' => 'Product Management']));

    userDashboardEntry($organization, $lead, teamExportLocal('2026-10-07 09:26'), 34 * 60, ['project_id' => $project->id, 'task_id' => $task->id]);
    userDashboardEntry($organization, $bruno, teamExportLocal('2026-10-07 10:00'), 600, ['project_id' => $project->id, 'manually_adjusted_at' => now()]);
    userDashboardEntry($organization, $bruno, teamExportLocal('2026-10-06 22:30'), 3600 + 5, ['project_id' => $project->id]);
    userDashboardEntry($organization, $lead, teamExportLocal('2026-10-07 12:00'), 0, ['project_id' => $project->id, 'ended_at' => null]);

    leadEveryProject($lead);

    $rows = teamExportRows(actingAs($lead)->get(teamDashboardExportUrl($organization, ['period' => '7d'])));

    expect($rows)->toBe([
        ['Person', 'Date', 'Start', 'End', 'Duration', 'Project', 'Task', 'Type'],
        ['Bruno Busy', '2026-10-06', '22:30', '23:30', '1:00:05', 'DevSquad Chronos', 'No task', 'Worked'],
        ['Bruno Busy', '2026-10-07', '10:00', '10:10', '0:10:00', 'DevSquad Chronos', 'No task', 'Manually adjusted'],
        ['Olivia Lead', '2026-10-07', '09:26', '10:00', '0:34:00', 'DevSquad Chronos', 'Product Management', 'Worked'],
    ])
        ->and(teamDashboardSlot($lead, 'summary', ['period' => '7d'])['trackedSeconds'])->toBe(3605 + 600 + 34 * 60);
});

test('the people, project and role filters apply to the export', function (): void {
    $lead         = teamExportLead();
    $organization = $lead->currentOrganization;
    $bruno        = teamExportPerson($organization, 'Bruno Busy');
    $alpha        = teamExportProject($organization, 'Alpha');
    $beta         = teamExportProject($organization, 'Beta');

    attachToProject($organization, $alpha, $lead);
    attachToProject($organization, $alpha, $bruno);

    userDashboardEntry($organization, $lead, teamExportLocal('2026-10-07 09:00'), 600, ['project_id' => $alpha->id]);
    userDashboardEntry($organization, $bruno, teamExportLocal('2026-10-07 09:00'), 600, ['project_id' => $alpha->id]);
    userDashboardEntry($organization, $bruno, teamExportLocal('2026-10-07 10:00'), 600, ['project_id' => $beta->id]);

    leadEveryProject($lead);

    $people  = teamExportRows(actingAs($lead)->get(teamDashboardExportUrl($organization, ['people' => [$bruno->id]])));
    $project = teamExportRows(actingAs($lead)->get(teamDashboardExportUrl($organization, ['project' => [$alpha->id]])));
    $role    = teamExportRows(actingAs($lead)->get(teamDashboardExportUrl($organization, ['role' => [DefaultOrganizationRoles::MANAGER]])));

    expect(array_column(array_slice($people, 1), 0))->toBe(['Bruno Busy', 'Bruno Busy'])
        ->and(array_column(array_slice($project, 1), 5))->toBe(['Alpha', 'Alpha'])
        ->and(array_column(array_slice($role, 1), 0))->toBe(['Olivia Lead']);
});

test('a manager only exports project peers on their own projects, whatever people they ask for', function (): void {
    $lead         = teamExportLead();
    $organization = $lead->currentOrganization;
    $manager      = teamExportPerson($organization, 'Manny Manager', DefaultOrganizationRoles::MANAGER);
    $peer         = teamExportPerson($organization, 'Paula Peer');
    $stranger     = teamExportPerson($organization, 'Sam Stranger');
    $own          = teamExportProject($organization, 'Own');
    $other        = teamExportProject($organization, 'Other');

    attachToProject($organization, $own, $manager);
    attachToProject($organization, $own, $peer);
    attachToProject($organization, $other, $stranger);

    userDashboardEntry($organization, $peer, teamExportLocal('2026-10-07 09:00'), 600, ['project_id' => $own->id]);
    userDashboardEntry($organization, $peer, teamExportLocal('2026-10-07 10:00'), 600, ['project_id' => $other->id]);
    userDashboardEntry($organization, $stranger, teamExportLocal('2026-10-07 09:00'), 600, ['project_id' => $other->id]);

    $rows = teamExportRows(actingAs($manager)->get(teamDashboardExportUrl($organization, ['people' => [$stranger->id, $peer->id]])));

    expect(array_slice($rows, 1))->toHaveCount(1)
        ->and($rows[1][0])->toBe('Paula Peer')
        ->and($rows[1][5])->toBe('Own');
});

test('a member cannot export the team and is sent to their user dashboard', function (): void {
    $lead   = teamExportLead();
    $member = teamExportPerson($lead->currentOrganization, 'Mia Member');

    actingAs($member)
        ->get(teamDashboardExportUrl($lead->currentOrganization))
        ->assertRedirect(userDashboardUrl($lead->currentOrganization));
});

test('text cells that look like formulas are neutralized, person names included', function (): void {
    $lead         = teamExportLead();
    $organization = $lead->currentOrganization;
    $lead->update(['name' => '=cmd']);
    $project = teamExportProject($organization, '+x');
    $task    = $organization->run(fn() => Task::factory()->create(['project_id' => $project->id, 'title' => '@y']));

    userDashboardEntry($organization, $lead, teamExportLocal('2026-10-07 09:00'), 600, ['project_id' => $project->id, 'task_id' => $task->id]);

    leadEveryProject($lead);

    $rows = teamExportRows(actingAs($lead)->get(teamDashboardExportUrl($organization)));

    expect($rows[1][0])->toBe("'=cmd")
        ->and($rows[1][5])->toBe("'+x")
        ->and($rows[1][6])->toBe("'@y");
});

test('an empty selection exports only the header row', function (): void {
    $lead = teamExportLead();

    leadEveryProject($lead);

    expect(teamExportRows(actingAs($lead)->get(teamDashboardExportUrl($lead->currentOrganization))))
        ->toBe([['Person', 'Date', 'Start', 'End', 'Duration', 'Project', 'Task', 'Type']]);
});

test('the export is throttled to ten requests a minute', function (): void {
    $lead = teamExportLead();
    $url  = teamDashboardExportUrl($lead->currentOrganization);

    leadEveryProject($lead);

    foreach (range(1, 10) as $_) {
        actingAs($lead)->get($url)->assertOk();
    }

    actingAs($lead)->get($url)->assertTooManyRequests();
});
