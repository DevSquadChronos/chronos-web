<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;

/** @return array<int, array<int, string|null>> */
function exportRows(TestResponse $response): array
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

/** @return array<int, string> */
function exportHeader(): array
{
    return ['Date', 'Start', 'End', 'Duration', 'Project', 'Task', 'Type'];
}

function exportUser(): User
{
    return User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'America/Sao_Paulo']);
}

function exportLocal(string $dateTime): CarbonImmutable
{
    return CarbonImmutable::parse($dateTime, 'America/Sao_Paulo');
}

function exportProject(Organization $organization, string $name): Project
{
    return $organization->run(fn() => Project::factory()->create(['name' => $name]));
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-07 15:00:00', 'UTC'));
});

test('the export downloads a private csv named after the window', function (): void {
    $user = exportUser();

    $response = actingAs($user)->get(userDashboardExportUrl($user->currentOrganization, ['period' => '7d']));

    $response->assertOk();

    expect($response->headers->get('Content-Type'))->toContain('text/csv')
        ->and($response->headers->get('Content-Disposition'))->toMatch('/^attachment; filename="?chronos-time-2026-10-01-2026-10-07\.csv"?$/')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('rows are the user closed entries of the window in local time', function (): void {
    $user         = exportUser();
    $organization = $user->currentOrganization;
    $project      = exportProject($organization, 'DevSquad Chronos');
    $task         = $organization->run(fn() => Task::factory()->create(['project_id' => $project->id, 'title' => 'Product Management']));

    userDashboardEntry($organization, $user, exportLocal('2026-10-07 09:26'), 34 * 60, ['project_id' => $project->id, 'task_id' => $task->id]);
    userDashboardEntry($organization, $user, exportLocal('2026-10-06 22:30'), 3600 + 5, ['project_id' => $project->id, 'manually_adjusted_at' => now()]);

    $rows = exportRows(actingAs($user)->get(userDashboardExportUrl($organization, ['period' => '7d'])));

    expect($rows)->toBe([
        exportHeader(),
        ['2026-10-06', '22:30', '23:30', '1:00:05', 'DevSquad Chronos', 'No task', 'Manually adjusted'],
        ['2026-10-07', '09:26', '10:00', '0:34:00', 'DevSquad Chronos', 'Product Management', 'Worked'],
    ]);
});

test('open entries, other members entries and deleted entries are left out', function (): void {
    $user         = exportUser();
    $organization = $user->currentOrganization;
    $teammate     = activeMemberOf($organization);
    $project      = exportProject($organization, 'Chronos');

    userDashboardEntry($organization, $user, exportLocal('2026-10-07 08:00'), 600, ['project_id' => $project->id]);
    userDashboardEntry($organization, $teammate, exportLocal('2026-10-07 08:00'), 600, ['project_id' => $project->id]);
    $deleted = userDashboardEntry($organization, $user, exportLocal('2026-10-07 09:00'), 600, ['project_id' => $project->id]);

    $organization->run(function () use ($deleted, $user, $project): void {
        $deleted->delete();

        TimeEntry::factory()->forUser($user->id)->forProject($project)->open()->create([
            'started_at' => exportLocal('2026-10-07 11:00')->utc(),
        ]);
    });

    $rows = exportRows(actingAs($user)->get(userDashboardExportUrl($organization)));

    expect($rows)->toHaveCount(2)
        ->and($rows[1][1])->toBe('08:00');
});

test('the durations add up to the tracked time on the dashboard', function (): void {
    $user         = exportUser();
    $organization = $user->currentOrganization;

    userDashboardEntry($organization, $user, exportLocal('2026-10-07 08:00'), 3725);
    userDashboardEntry($organization, $user, exportLocal('2026-10-05 13:00'), 1801, ['tracked_seconds' => 1200]);
    userDashboardEntry($organization, $user, exportLocal('2026-10-02 23:50'), 900);

    $organization->run(fn() => TimeEntry::factory()->forUser($user->id)->open()->create([
        'started_at' => exportLocal('2026-10-07 12:00')->utc(),
    ]));

    $rows    = array_slice(exportRows(actingAs($user)->get(userDashboardExportUrl($organization, ['period' => '7d']))), 1);
    $seconds = array_sum(array_map(function (array $row) {
        [$hours, $minutes, $secs] = array_map(intval(...), explode(':', $row[3]));

        return $hours * 3600 + $minutes * 60 + $secs;
    }, $rows));

    expect($seconds)->toBe(3725 + 1200 + 900)
        ->and($seconds)->toBe(userDashboardSlot($user, 'summary', ['period' => '7d'])['trackedSeconds']);
});

test('names that a spreadsheet would run as a formula are escaped', function (string $name): void {
    $user         = exportUser();
    $organization = $user->currentOrganization;
    $project      = exportProject($organization, $name);
    $task         = $organization->run(fn() => Task::factory()->create(['project_id' => $project->id, 'title' => $name]));

    userDashboardEntry($organization, $user, exportLocal('2026-10-07 08:00'), 600, ['project_id' => $project->id, 'task_id' => $task->id]);

    $row = exportRows(actingAs($user)->get(userDashboardExportUrl($organization)))[1];

    expect($row[4])->toBe("'" . $name)
        ->and($row[5])->toBe("'" . $name);
})->with([
    'equals'          => '=HYPERLINK("http://evil.test","click")',
    'plus'            => '+1+1',
    'minus'           => '-1+1',
    'at'              => '@SUM(A1)',
    'tab'             => "\tTabbed",
    'carriage return' => "\rReturned",
]);

test('a member parameter is ignored and the file holds only the signed-in user rows', function (): void {
    $user         = exportUser();
    $organization = $user->currentOrganization;
    $teammate     = activeMemberOf($organization);

    userDashboardEntry($organization, $user, exportLocal('2026-10-07 08:00'), 600);
    userDashboardEntry($organization, $teammate, exportLocal('2026-10-07 09:00'), 600);

    $rows = exportRows(actingAs($user)->get(userDashboardExportUrl($organization, ['member' => $teammate->id])));

    expect($rows)->toHaveCount(2)
        ->and($rows[1][1])->toBe('08:00');
});

test('an invalid range redirects back with errors', function (): void {
    $user = exportUser();

    actingAs($user)
        ->get(userDashboardExportUrl($user->currentOrganization, ['period' => 'range', 'start' => '2026-10-07', 'end' => '2026-10-01']))
        ->assertRedirect()
        ->assertSessionHasErrors('end');
});

test('an empty window exports the header row only', function (): void {
    $user = exportUser();

    expect(exportRows(actingAs($user)->get(userDashboardExportUrl($user->currentOrganization))))->toBe([exportHeader()]);
});

test('the export is limited to ten downloads a minute', function (): void {
    $user = exportUser();
    $url  = userDashboardExportUrl($user->currentOrganization);

    foreach (range(1, 10) as $attempt) {
        actingAs($user)->get($url)->assertOk();
    }

    actingAs($user)->get($url)->assertTooManyRequests();
});
