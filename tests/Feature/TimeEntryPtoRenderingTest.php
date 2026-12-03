<?php

declare(strict_types = 1);

use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Models\Organization;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function ptoEntryFor(Organization $organization, User $member, string $startedAt = '2026-09-15T06:00:00Z'): TimeEntry
{
    return $organization->run(function () use ($member, $startedAt): TimeEntry {
        $started = CarbonImmutable::parse($startedAt);

        return TimeEntry::factory()->pto()->forUser($member->id)->create([
            'started_at' => $started,
            'ended_at'   => $started->addHours(8),
        ]);
    });
}

/** @return array<int, array<int, string|null>> */
function ptoExportRows(TestResponse $response): array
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

test('the edit time page lists a pto entry without a project and labels its band pto', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    ptoEntryFor($organization, $member);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('time/edit')
            ->has('entries.data', 1)
            ->where('entries.data.0.project', null)
            ->where('entries.data.0.task', null)
            ->where('entries.data.0.source', 'pto')
            ->where('timeline.0.label', 'PTO')
            ->where('timeline.0.isPto', true));
});

test('the edit time page does not flag a tracked band as pto', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('timeline.0.isPto', false));
});

test('the today report flags a pto band as pto', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-04T15:00:00Z'));

    $owner  = User::factory()->withOrganization()->create();
    $member = Tests\Support\TodayReport::member($owner->currentOrganization, 'Dora');

    $owner->currentOrganization->run(fn() => TimeEntry::factory()->pto()->forUser($member->id)->create([
        'started_at' => '2026-11-04 09:00:00',
        'ended_at'   => '2026-11-04 12:00:00',
    ]));

    $row = Tests\Support\TodayReport::rowOf(Tests\Support\TodayReport::rows($owner), $member);

    expect($row['bands'][0]['isPto'])->toBeTrue();
});

test('the user dashboard timeline labels a pto band pto', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-15 18:00:00', 'UTC'));

    $member = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);

    ptoEntryFor($member->currentOrganization, $member);

    $day = userDashboardSlot($member, 'timeline')['days'][0];

    expect($day['bands'])->toHaveCount(1)
        ->and($day['bands'][0]['label'])->toBe('PTO')
        ->and($day['bands'][0]['isPto'])->toBeTrue();
});

test('the dashboard export writes pto as the project of a pto entry', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-15 18:00:00', 'UTC'));

    $member       = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;

    ptoEntryFor($organization, $member);

    $rows = ptoExportRows(actingAs($member)->get(userDashboardExportUrl($organization, ['period' => '7d'])));

    expect($rows[1])->toBe(['2026-09-15', '06:00', '14:00', '8:00:00', 'PTO', 'No task', 'Manually adjusted']);
});

test('the desktop api returns a pto entry with no project and its source', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    ptoEntryFor($organization, $member);

    $this->withHeaders(tokenHeaderFor($member))
        ->getJson("/api/organizations/{$organization->slug}/time-entries?" . http_build_query([
            'from' => '2026-09-15T00:00:00.000Z',
            'to'   => '2026-09-16T00:00:00.000Z',
        ]))
        ->assertOk()
        ->assertJsonPath('entries.0.project', null)
        ->assertJsonPath('entries.0.source', 'pto');
});

test('the user dashboard ranks a pto entry under pto in projects and top tasks', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-15 18:00:00', 'UTC'));

    $member = User::factory()->withOrganization(role: DefaultOrganizationRoles::MEMBER)->create(['timezone' => 'UTC']);

    ptoEntryFor($member->currentOrganization, $member);

    expect(userDashboardSlot($member, 'topProjects')['slices'][0]['label'])->toBe('PTO')
        ->and(userDashboardSlot($member, 'topTasks')['tasks'][0]['projectName'])->toBe('PTO');
});

test('the edit time worked total counts only the part of a pto that carries into the viewed day', function (): void {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Phoenix']);
    $organization = $member->currentOrganization;

    ptoEntryFor($organization, $member, '2026-09-16T00:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-16'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('carriedOver.label', 'PTO')
            ->where('carriedOver.isPto', true)
            ->where('summary.trackedSeconds', 3_600));
});

test('the edit time worked total counts only the part of a pto that falls inside the viewed day', function (): void {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Phoenix']);
    $organization = $member->currentOrganization;

    ptoEntryFor($organization, $member, '2026-09-16T00:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('summary.trackedSeconds', 25_200));
});

test('the edit time worked total adds tracked time to the carried over pto portion', function (): void {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Phoenix']);
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    ptoEntryFor($organization, $member, '2026-09-16T00:00:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-16T15:00:00Z', '2026-09-16T16:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-16'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('summary.trackedSeconds', 7_200));
});

test('the edit time summary leaves pto out of the started and finished times', function (): void {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Phoenix']);
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    ptoEntryFor($organization, $member, '2026-09-16T01:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('summary.startedAt', null)
            ->where('summary.finishedAt', null)
            ->where('summary.trackedSeconds', 21_600));

    editTimeEntryFor($organization, $member, $project, '2026-09-15T15:00:00Z', '2026-09-15T16:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('summary.startedAt', '2026-09-15T15:00:00.000Z')
            ->where('summary.finishedAt', '2026-09-15T16:00:00.000Z'));
});
