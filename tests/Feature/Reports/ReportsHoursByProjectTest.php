<?php

declare(strict_types = 1);

use App\Actions\Reports\ResolveProjectPendingSync;
use App\Models\Organization;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Support\DefaultOrganizationRoles;

const HOURS_BY_PROJECT_HOUR = 3600;

function hoursByProjectProject(Organization $organization, string $name): Project
{
    return $organization->run(fn() => Project::factory()->create(['name' => $name]));
}

test('the section is only sent on the overview tab when people match', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    reportsTrack($organization, $owner, $project);

    expect(reportsHoursByProject($owner))->not->toBeNull()
        ->and(reportsHoursByProject($owner, ['tab' => 'overview']))->not->toBeNull()
        ->and(reportsHoursByProject($owner, ['tab' => 'today']))->toBeNull()
        ->and(reportsHoursByProject($owner, ['team' => [DefaultOrganizationRoles::ADMIN]]))->toBeNull();
});

test('a project share is its tracked time over the total tracked time', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectProject($organization, 'Borealis');

    reportsTrack($organization, $owner, $apollo, seconds: 30 * HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00', 90 * HOURS_BY_PROJECT_HOUR);

    $section = reportsHoursByProject($owner);

    expect($section['totalSeconds'])->toBe(120 * HOURS_BY_PROJECT_HOUR)
        ->and($section['projectCount'])->toBe(2)
        ->and(collect($section['projects'])->pluck('share', 'name')->all())->toBe(['Borealis' => 75, 'Apollo' => 25]);
});

test('rounded project shares always add up to 100', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectProject($organization, 'Borealis');
    $cirrus   = hoursByProjectProject($organization, 'Cirrus');

    reportsTrack($organization, $owner, $apollo, seconds: 257 * 60);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00', 197 * 60);
    reportsTrack($organization, $owner, $cirrus, '2026-10-23 10:00:00', 46 * 60);

    $section = reportsHoursByProject($owner);

    expect(array_sum(array_column($section['projects'], 'share')))->toBe(100)
        ->and(array_sum(array_column($section['slices'], 'percentage')))->toBe(100)
        ->and(array_sum(array_column($section['people'][0]['projects'], 'share')))->toBe(100);
});

test('projects are ordered by tracked time with a name tie-break and the total is their sum', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $zeta = hoursByProjectProject($organization, 'Zeta');
    $big  = hoursByProjectProject($organization, 'Big');

    reportsTrack($organization, $owner, $zeta, seconds: HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $owner, $apollo, '2026-10-22 10:00:00', HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $owner, $big, '2026-10-23 10:00:00', 2 * HOURS_BY_PROJECT_HOUR);

    $section = reportsHoursByProject($owner);

    expect(array_column($section['projects'], 'name'))->toBe(['Big', 'Apollo', 'Zeta'])
        ->and(array_sum(array_column($section['projects'], 'seconds')))->toBe($section['totalSeconds'])
        ->and($section['totalSeconds'])->toBe(4 * HOURS_BY_PROJECT_HOUR);
});

test('each project lists the people who worked on it with their share of the project', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $dev = reportsMember($organization, 'Dev One');

    reportsTrack($organization, $owner, $project, seconds: HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $dev, $project, '2026-10-22 10:00:00', 3 * HOURS_BY_PROJECT_HOUR);

    $row = reportsHoursByProject($owner)['projects'][0];

    expect($row['peopleCount'])->toBe(2)
        ->and(array_column($row['people'], 'name'))->toBe(['Dev One', 'Olivia Owner'])
        ->and(array_column($row['people'], 'share'))->toBe([75, 25])
        ->and(array_column($row['people'], 'role'))->toBe(['Developer', 'Owner'])
        ->and(array_sum(array_column($row['people'], 'seconds')))->toBe($row['seconds']);
});

test('the chart shows the five projects with the most time and no other slice', function () {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    foreach (range(1, 7) as $hours) {
        reportsTrack($organization, $owner, hoursByProjectProject($organization, "Project {$hours}"), '2026-10-21 10:00:00', $hours * HOURS_BY_PROJECT_HOUR);
    }

    $section = reportsHoursByProject($owner);

    expect(array_column($section['slices'], 'label'))->toBe(['Project 7', 'Project 6', 'Project 5', 'Project 4', 'Project 3'])
        ->and(array_column($section['slices'], 'key'))->not->toContain('other')
        ->and($section['slices'][0]['percentage'])->toBe(25)
        ->and($section['projectCount'])->toBe(7);
});

test('the chart shows every project when there are fewer than five', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    reportsTrack($organization, $owner, $project);
    reportsTrack($organization, $owner, hoursByProjectProject($organization, 'Borealis'), '2026-10-22 10:00:00');

    expect(reportsHoursByProject($owner)['slices'])->toHaveCount(2);
});

test('selecting a project leaves that project alone at one hundred percent', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectProject($organization, 'Borealis');

    reportsTrack($organization, $owner, $apollo);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00');

    $section = reportsHoursByProject($owner, ['project' => [$borealis->id]]);

    expect(array_column($section['projects'], 'name'))->toBe(['Borealis'])
        ->and($section['projects'][0]['share'])->toBe(100)
        ->and($section['totalSeconds'])->toBe(600);
});

test('the person and team filters narrow every figure', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $dev     = reportsMember($organization, 'Dev One');
    $manager = reportsMember($organization, 'Pat Manager', DefaultOrganizationRoles::MANAGER);

    reportsTrack($organization, $owner, $project, seconds: HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $dev, $project, '2026-10-22 10:00:00', 2 * HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $manager, $project, '2026-10-23 10:00:00', 4 * HOURS_BY_PROJECT_HOUR);

    expect(reportsHoursByProject($owner, ['person' => [$dev->id]])['totalSeconds'])->toBe(2 * HOURS_BY_PROJECT_HOUR)
        ->and(reportsHoursByProject($owner, ['team' => [DefaultOrganizationRoles::MANAGER]])['totalSeconds'])->toBe(4 * HOURS_BY_PROJECT_HOUR)
        ->and(reportsHoursByProject($owner, ['team' => [DefaultOrganizationRoles::MANAGER], 'person' => [$manager->id]])['peopleCount'])->toBe(1);
});

test('days after today and deleted entries are not counted', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    reportsTrack($organization, $owner, $project, '2026-10-27 10:00:00');
    reportsTrack($organization, $owner, $project, '2026-10-30 10:00:00', 5 * HOURS_BY_PROJECT_HOUR);

    $organization->run(function () use ($owner, $project): void {
        $deleted = TimeEntry::factory()->create([
            'user_id'         => $owner->id,
            'project_id'      => $project->id,
            'started_at'      => '2026-10-28 08:00:00',
            'ended_at'        => '2026-10-28 09:00:00',
            'tracked_seconds' => HOURS_BY_PROJECT_HOUR,
        ]);
        $deleted->delete();
    });

    expect(reportsHoursByProject($owner, ['period' => 'this-week'])['totalSeconds'])->toBe(600);
});

test('a pto day is not counted as project time', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    reportsTrack($organization, $owner, $apollo, seconds: 2 * HOURS_BY_PROJECT_HOUR);
    reportsPto($organization, $owner, '2026-10-22 12:00:00');

    $section = reportsHoursByProject($owner);

    expect(array_column($section['projects'], 'name'))->toBe(['Apollo'])
        ->and($section['totalSeconds'])->toBe(2 * HOURS_BY_PROJECT_HOUR)
        ->and($section['people'][0]['seconds'])->toBe(2 * HOURS_BY_PROJECT_HOUR)
        ->and($section['people'][0]['mainProject'])->toBe(['id' => $apollo->id, 'name' => 'Apollo']);
});

test('the period follows the viewer timezone', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $project] = reportsOrganization();

    $owner->update(['timezone' => 'Europe/Berlin']);

    reportsTrack($organization, $owner, $project, '2026-10-25 23:30:00');

    expect(reportsHoursByProject($owner, ['period' => 'last-week'])['totalSeconds'])->toBe(0)
        ->and(reportsHoursByProject($owner, ['period' => 'this-week'])['totalSeconds'])->toBe(600);
});

test('people who matched but tracked nothing give an empty section', function () {
    ['owner' => $owner] = reportsOrganization();

    $section = reportsHoursByProject($owner);

    expect($section['totalSeconds'])->toBe(0)
        ->and($section['projects'])->toBe([])
        ->and($section['slices'])->toBe([])
        ->and($section['projectCount'])->toBe(0);
});

test('each person lists their projects with their share of the person and a main project', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectProject($organization, 'Borealis');

    reportsTrack($organization, $owner, $apollo, seconds: HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00', 3 * HOURS_BY_PROJECT_HOUR);

    $person = reportsHoursByProject($owner)['people'][0];

    expect($person['name'])->toBe('Olivia Owner')
        ->and($person['seconds'])->toBe(4 * HOURS_BY_PROJECT_HOUR)
        ->and($person['projectCount'])->toBe(2)
        ->and($person['mainProject'])->toBe(['id' => $borealis->id, 'name' => 'Borealis'])
        ->and(array_column($person['projects'], 'name'))->toBe(['Borealis', 'Apollo'])
        ->and(array_column($person['projects'], 'share'))->toBe([75, 25])
        ->and(array_sum(array_column($person['projects'], 'seconds')))->toBe($person['seconds']);
});

test('the main project of a tie is the first by name', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $zeta     = hoursByProjectProject($organization, 'Zeta');
    $borealis = hoursByProjectProject($organization, 'Borealis');

    reportsTrack($organization, $owner, $zeta, seconds: HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00', HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $owner, $apollo, '2026-10-23 10:00:00', HOURS_BY_PROJECT_HOUR);

    expect(reportsHoursByProject($owner)['people'][0]['mainProject']['name'])->toBe('Apollo');
});

test('people are ordered by tracked time and a person on several projects counts once', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectProject($organization, 'Borealis');
    $dev      = reportsMember($organization, 'Dev One');

    reportsTrack($organization, $owner, $apollo, seconds: HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00', HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $dev, $apollo, '2026-10-23 10:00:00', 3 * HOURS_BY_PROJECT_HOUR);

    $section = reportsHoursByProject($owner);

    expect(array_column($section['people'], 'name'))->toBe(['Dev One', 'Olivia Owner'])
        ->and(array_column($section['people'], 'role'))->toBe(['Developer', 'Owner'])
        ->and($section['peopleCount'])->toBe(2)
        ->and(array_sum(array_column($section['people'], 'seconds')))->toBe($section['totalSeconds']);
});

test('with a project filter a person only lists the selected project', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectProject($organization, 'Borealis');

    reportsTrack($organization, $owner, $apollo);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00');

    $person = reportsHoursByProject($owner, ['project' => [$borealis->id]])['people'][0];

    expect(array_column($person['projects'], 'name'))->toBe(['Borealis'])
        ->and($person['projectCount'])->toBe(1)
        ->and($person['projects'][0]['share'])->toBe(100);
});

test('a client project with hours not in the os hub shows them as pending', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectProject($organization, 'Borealis');

    reportsTrack($organization, $owner, $apollo, seconds: 12 * HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00', 2 * HOURS_BY_PROJECT_HOUR);

    $this->mock(ResolveProjectPendingSync::class)
        ->shouldReceive('handle')
        ->andReturnUsing(fn(int $projectId) => $projectId === $apollo->id ? 6 * HOURS_BY_PROJECT_HOUR : 0);

    $section  = reportsHoursByProject($owner);
    $projects = collect($section['projects'])->keyBy('name');

    expect($projects['Apollo']['sync'])->toBe(['status' => 'pending', 'pendingSeconds' => 21600])
        ->and($projects['Borealis']['sync'])->toBe(['status' => 'synced', 'pendingSeconds' => 0])
        ->and($section['pendingSeconds'])->toBe(21600);
});

test('the pending total is the sum over the listed projects', function () {
    ['owner' => $owner, 'organization' => $organization, 'project' => $apollo] = reportsOrganization();

    $borealis = hoursByProjectProject($organization, 'Borealis');

    reportsTrack($organization, $owner, $apollo, seconds: 8 * HOURS_BY_PROJECT_HOUR);
    reportsTrack($organization, $owner, $borealis, '2026-10-22 10:00:00', 4 * HOURS_BY_PROJECT_HOUR);

    $this->mock(ResolveProjectPendingSync::class)
        ->shouldReceive('handle')
        ->andReturnUsing(fn(int $projectId) => $projectId === $apollo->id ? 7200 : 3600);

    $section = reportsHoursByProject($owner);

    expect($section['pendingSeconds'])->toBe(10800)
        ->and(reportsHoursByProject($owner, ['project' => [$borealis->id]])['pendingSeconds'])->toBe(3600);
});

test('pending time never exceeds the tracked time and every project is synced or pending', function () {
    ['owner' => $owner, 'organization' => $organization] = reportsOrganization();

    foreach (range(1, 6) as $hours) {
        reportsTrack($organization, $owner, hoursByProjectProject($organization, "Project {$hours}"), '2026-10-21 10:00:00', $hours * HOURS_BY_PROJECT_HOUR + 59);
    }

    $section = reportsHoursByProject($owner);

    expect($section['projects'])->each(fn($project) => $project->sync->status->toBeIn(['synced', 'pending']))
        ->and(collect($section['projects'])->every(fn(array $project) => $project['sync']['pendingSeconds'] <= $project['seconds']))->toBeTrue()
        ->and(collect($section['projects'])->every(fn(array $project) => ($project['sync']['status'] === 'pending') === ($project['sync']['pendingSeconds'] > 0)))->toBeTrue()
        ->and($section['pendingSeconds'])->toBe(array_sum(array_map(fn(array $project) => $project['sync']['pendingSeconds'], $section['projects'])));
});
