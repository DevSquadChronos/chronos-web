<?php

declare(strict_types = 1);

use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

function editTimeDayUrl(Organization | string $organization): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;

    return route('time.day.update', ['organization' => $slug]);
}

test('guests are redirected to the login page', function () {
    $organization = Organization::factory()->create();

    get(editTimeUrl($organization))->assertRedirect(route('login'));
});

test('the page renders the day summary and the member entries ordered by start time', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T12:15:00Z', '2026-09-15T12:45:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T10:42:00Z', '2026-09-15T12:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->component('time/edit')
            ->where('date', '2026-09-15')
            ->where('timezone', 'UTC')
            ->where('summary.trackedSeconds', 6480)
            ->where('summary.startedAt', '2026-09-15T10:42:00.000Z')
            ->where('summary.finishedAt', '2026-09-15T12:45:00.000Z')
            ->has('entries', 2)
            ->where('entries.0.startedAt', '2026-09-15T10:42:00.000Z')
            ->where('entries.1.startedAt', '2026-09-15T12:15:00.000Z')
            ->where('entries.0.project.name', 'Notion: DevSquad')
            ->where('entries.0.isRunning', false));
});

test('only the signed in member entries are listed', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $colleague    = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $mine = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');
    editTimeEntryFor($organization, $colleague, $project, '2026-09-15T11:00:00Z', '2026-09-15T12:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries', 1)
            ->where('entries.0.id', $mine->id));
});

test('a day without entries renders an empty day', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries', 0)
            ->where('summary.trackedSeconds', 0)
            ->where('summary.startedAt', null)
            ->where('summary.finishedAt', null));
});

test('the day defaults to today in the member timezone', function () {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $member->currentOrganization;

    $today = CarbonImmutable::now('America/Sao_Paulo')->toDateString();

    actingAs($member)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('date', $today));
});

test('the viewed day never reaches the url', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $today = CarbonImmutable::now('UTC')->toDateString();

    expect(editTimeUrl($organization))->not->toContain('date');

    actingAs($member)
        ->get(editTimeUrl($organization) . '?date=2026-09-15')
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('date', $today));
});

test('choosing a day stores it and the page follows', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->put(editTimeDayUrl($organization), ['date' => '2026-09-15'])
        ->assertRedirect()
        ->assertSessionHas(ShowDayRequest::SESSION_KEY, '2026-09-15');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('date', '2026-09-15'));
});

test('a day that is not a calendar date is refused', function () {
    $member = User::factory()->withOrganization()->create();

    actingAs($member)
        ->put(editTimeDayUrl($member->currentOrganization), ['date' => '15-09-2026'])
        ->assertSessionHasErrors('date');

    actingAs($member)
        ->put(editTimeDayUrl($member->currentOrganization), ['date' => '2026-13-45'])
        ->assertSessionHasErrors('date');
});

test('a day that has not happened yet is refused', function () {
    $member = User::factory()->withOrganization()->create();

    $tomorrow = CarbonImmutable::now('UTC')->addDay()->toDateString();

    actingAs($member)
        ->put(editTimeDayUrl($member->currentOrganization), ['date' => $tomorrow])
        ->assertSessionHasErrors('date');
});

test('a stored day that is no longer reachable falls back to today', function () {
    $member = User::factory()->withOrganization()->create();

    $today    = CarbonImmutable::now('UTC')->toDateString();
    $tomorrow = CarbonImmutable::now('UTC')->addDay()->toDateString();

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => $tomorrow])
        ->get(editTimeUrl($member->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('date', $today));
});

test('a running entry is marked and carries no end time', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', null);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('entries.0.endedAt', null)
            ->where('entries.0.isRunning', true));
});

test('a member of another organization is refused with a not found response', function () {
    $member   = User::factory()->withOrganization()->create();
    $outsider = User::factory()->withOrganization()->create();

    actingAs($outsider)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($member->currentOrganization))
        ->assertNotFound();
});

test('a deactivated member is sent away from the page', function () {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertRedirect(route('login'));
});

test('a deep link highlights the entry it names', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['entry' => $entry->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('highlightedEntryId', $entry->id));
});

test('a deep link opens the day its entry belongs to', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-16T01:30:00Z', '2026-09-16T02:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-10'])
        ->get(editTimeUrl($organization, ['entry' => $entry->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('date', '2026-09-16')
            ->where('highlightedEntryId', $entry->id)
            ->has('entries', 1));
});

test('a deep link naming another member entry reveals nothing about its day', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $colleague    = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $theirs = editTimeEntryFor($organization, $colleague, $project, '2026-09-16T09:00:00Z', '2026-09-16T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['entry' => $theirs->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('date', '2026-09-15')
            ->where('highlightedEntryId', null));
});

test('a deep link without an entry highlights nothing', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('highlightedEntryId', null));
});

test('a deep link naming an unknown entry still renders the day', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['entry' => 999999]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries', 1)
            ->where('highlightedEntryId', null));
});

test('a deep link naming another member entry reveals nothing', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $colleague    = activeMemberOf($organization);
    $project      = editTimeProjectFor($organization, $member);

    $theirs = editTimeEntryFor($organization, $colleague, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['entry' => $theirs->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries', 0)
            ->where('highlightedEntryId', null));
});

test('an entry whose project was removed still renders', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(function () use ($entry, $project) {
        Task::factory()->create(['project_id' => $project->id]);

        $entry->forceFill(['task_id' => null])->save();
    });

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('entries.0.task', null));
});

test('the day is read with a flat number of queries however many entries it holds', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $organization->run(function () use ($project, $member) {
        foreach (range(0, 9) as $index) {
            $task = Task::factory()->create(['project_id' => $project->id]);

            TimeEntry::factory()->create([
                'project_id'       => $project->id,
                'task_id'          => $task->id,
                'user_id'          => $member->id,
                'started_at'       => CarbonImmutable::parse('2026-09-15T08:00:00Z')->addHour($index),
                'ended_at'         => CarbonImmutable::parse('2026-09-15T08:30:00Z')->addHour($index),
                'captured_seconds' => 1800,
                'tracked_seconds'  => 1800,
            ]);
        }
    });

    actingAs($member);

    $queries = capturedQueries(function () use ($organization) {
        $this->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
            ->get(editTimeUrl($organization))->assertOk();
    });

    expect(queriesTouching($queries, 'time_entries'))->toBe(1)
        ->and(queriesTouching($queries, '"tasks"'))->toBeLessThanOrEqual(2);
});

test('the member stored timezone decides which entries belong to the viewed day', function () {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $lateEvening = editTimeEntryFor($organization, $member, $project, '2026-09-16T01:30:00Z', '2026-09-16T02:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('timezone', 'America/Sao_Paulo')
            ->has('entries', 1)
            ->where('entries.0.id', $lateEvening->id));

    $member->update(['timezone' => 'UTC']);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->has('entries', 0));
});

test('a member with no stored timezone falls back to UTC and is told so', function () {
    $member       = User::factory()->withOrganization()->create(['timezone' => null]);
    $organization = $member->currentOrganization;

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('timezone', 'UTC')
            ->where('hasStoredTimezone', false));
});

test('an unusable stored timezone falls back to UTC instead of failing', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $member->forceFill(['timezone' => 'Mars/Olympus_Mons'])->save();

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('timezone', 'UTC'));
});

test('a member picks their timezone and it sticks', function () {
    $member       = User::factory()->withOrganization()->create(['timezone' => null]);
    $organization = $member->currentOrganization;

    actingAs($member)
        ->put(route('time.timezone.update', ['organization' => $organization->slug]), [
            'timezone' => 'America/Sao_Paulo',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($member->fresh()->timezone)->toBe('America/Sao_Paulo');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('timezone', 'America/Sao_Paulo')
            ->where('hasStoredTimezone', true));
});

test('an unusable timezone is refused', function () {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;

    actingAs($member)
        ->put(route('time.timezone.update', ['organization' => $organization->slug]), [
            'timezone' => 'Mars/Olympus_Mons',
        ])
        ->assertSessionHasErrors('timezone');

    expect($member->fresh()->timezone)->toBe('UTC');
});

test('the latest adjustment reason is shown on the row', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(function () use ($entry, $member) {
        TimeEntryAdjustment::factory()->updated()->forUser($member->id)->create([
            'time_entry_id' => $entry->id,
            'reason'        => 'Forgot to stop the tracker',
        ]);

        TimeEntryAdjustment::factory()->updated()->forUser($member->id)->create([
            'time_entry_id' => $entry->id,
            'reason'        => 'Wrong project',
        ]);
    });

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('entries.0.reason', 'Wrong project'));
});

test('the page lists the member live projects with their tasks', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $organization->run(function () use ($project, $member) {
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Claude Design']);

        $archived = Project::factory()->create(['archived_at' => now()]);
        DB::table('project_user')->insert([
            'project_id' => $archived->id,
            'user_id'    => $member->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    });

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('projects', 1)
            ->where('projects.0.id', $project->id)
            ->has('projects.0.tasks', 1)
            ->where('projects.0.tasks.0.title', 'Claude Design'));
});

test('a soft deleted entry no longer appears on the day', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(fn() => $entry->delete());

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->has('entries', 0));
});

test('an entry changed by somebody else names who changed it, on the owner own page', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $admin  = activeMemberOf($organization, DefaultOrganizationRoles::ADMIN);
    $member = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $admin->update(['name' => 'Ada Admin']);

    $project = editTimeProjectFor($organization, $member);
    $entry   = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(fn() => TimeEntryAdjustment::factory()->create([
        'time_entry_id' => $entry->id,
        'user_id'       => $admin->id,
        'reason'        => 'Corrected after standup',
    ]));

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('entries.0.reason', 'Corrected after standup')
                ->where('entries.0.changedBy.name', 'Ada Admin')
                ->where('entries.0.changedBy.id', $admin->id)
        );
});

test('an entry the owner changed themselves carries no attribution', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $project = editTimeProjectFor($organization, $member);
    $entry   = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(fn() => TimeEntryAdjustment::factory()->create([
        'time_entry_id' => $entry->id,
        'user_id'       => $member->id,
        'reason'        => 'Fixed it myself',
    ]));

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(
            fn(Assert $page) => $page
                ->where('entries.0.reason', 'Fixed it myself')
                ->where('entries.0.changedBy', null)
        );
});
