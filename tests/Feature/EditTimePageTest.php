<?php

declare(strict_types = 1);

use App\Actions\TimeEntries\CountScreenshotsOutsideEntry;
use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Models\JiraProject;
use App\Models\JiraTask;
use App\Models\Organization;
use App\Models\PlatformSetting;
use App\Models\Project;
use App\Models\Screenshot;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\TrackingSession;
use App\Models\TrackingSessionPeriod;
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

test('guests are redirected to the login page', function (): void {
    $organization = Organization::factory()->create();

    get(editTimeUrl($organization))->assertRedirect(route('login'));
});

test('the page renders the day summary and the member entries ordered by start time', function (): void {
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
            ->has('entries.data', 2)
            ->where('entries.data.0.startedAt', '2026-09-15T10:42:00.000Z')
            ->where('entries.data.1.startedAt', '2026-09-15T12:15:00.000Z')
            ->where('entries.data.0.project.name', 'Notion: DevSquad')
            ->where('entries.data.0.isRunning', false));
});

test('only the signed in member entries are listed', function (): void {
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
            ->has('entries.data', 1)
            ->where('entries.data.0.id', $mine->id));
});

test('a day without entries renders an empty day', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries.data', 0)
            ->where('summary.trackedSeconds', 0)
            ->where('summary.startedAt', null)
            ->where('summary.finishedAt', null));
});

test('the day defaults to today in the member timezone', function (): void {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $member->currentOrganization;

    $today = CarbonImmutable::now('America/Sao_Paulo')->toDateString();

    actingAs($member)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('date', $today));
});

test('the viewed day never reaches the url', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $today = CarbonImmutable::now('UTC')->toDateString();

    expect(editTimeUrl($organization))->not->toContain('date');

    actingAs($member)
        ->get(editTimeUrl($organization) . '?date=2026-09-15')
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('date', $today));
});

test('choosing a day stores it and the page follows', function (): void {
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

test('a day that is not a calendar date is refused', function (): void {
    $member = User::factory()->withOrganization()->create();

    actingAs($member)
        ->put(editTimeDayUrl($member->currentOrganization), ['date' => '15-09-2026'])
        ->assertSessionHasErrors('date');

    actingAs($member)
        ->put(editTimeDayUrl($member->currentOrganization), ['date' => '2026-13-45'])
        ->assertSessionHasErrors('date');
});

test('a day that has not happened yet is refused', function (): void {
    $member = User::factory()->withOrganization()->create();

    $tomorrow = CarbonImmutable::now('UTC')->addDay()->toDateString();

    actingAs($member)
        ->put(editTimeDayUrl($member->currentOrganization), ['date' => $tomorrow])
        ->assertSessionHasErrors('date');
});

test('a stored day that is no longer reachable falls back to today', function (): void {
    $member = User::factory()->withOrganization()->create();

    $today    = CarbonImmutable::now('UTC')->toDateString();
    $tomorrow = CarbonImmutable::now('UTC')->addDay()->toDateString();

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => $tomorrow])
        ->get(editTimeUrl($member->currentOrganization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('date', $today));
});

test('a running entry is marked and carries no end time', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', null);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('entries.data.0.endedAt', null)
            ->where('entries.data.0.isRunning', true));
});

test('the worked total adds the partially synced time of a running entry', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T08:00:00Z', '2026-09-15T09:00:00Z');
    $running = editTimeEntryFor($organization, $member, $project, '2026-09-15T10:00:00Z', null);

    $organization->run(function () use ($member, $running): void {
        $session = TrackingSession::factory()->startedBy($member)->create([
            'unsynced_elapsed_ms' => 125_900,
        ]);

        TrackingSessionPeriod::factory()->open()->create([
            'tracking_session_id' => $session->id,
            'time_entry_id'       => $running->id,
            'started_at'          => '2026-09-15T10:00:00Z',
        ]);
    });

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('summary.trackedSeconds', 3600 + 125)
            ->where('entries.data.0.trackedSeconds', 3600)
            ->where('entries.data.1.trackedSeconds', 125));
});

test('the partially synced time of a session that is no longer running is not added again', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $closed = editTimeEntryFor($organization, $member, $project, '2026-09-15T08:00:00Z', '2026-09-15T09:00:00Z');

    $organization->run(function () use ($member, $closed): void {
        $session = TrackingSession::factory()->startedBy($member)->create([
            'unsynced_elapsed_ms' => 125_000,
        ]);

        TrackingSessionPeriod::factory()->create([
            'tracking_session_id' => $session->id,
            'time_entry_id'       => $closed->id,
            'started_at'          => '2026-09-15T08:00:00Z',
            'ended_at'            => '2026-09-15T09:00:00Z',
        ]);
    });

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('summary.trackedSeconds', 3600));
});

test('a member of another organization is refused with a not found response', function (): void {
    $member   = User::factory()->withOrganization()->create();
    $outsider = User::factory()->withOrganization()->create();

    actingAs($outsider)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($member->currentOrganization))
        ->assertNotFound();
});

test('a deactivated member is sent away from the page', function (): void {
    PlatformSetting::factory()->organizationCreationDisabled()->create();

    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->users()->updateExistingPivot($member->id, ['deactivated_at' => now()]);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertRedirect(route('login'));
});

test('a deep link highlights the entry it names', function (): void {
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

test('a deep link opens the day its entry belongs to', function (): void {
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
            ->has('entries.data', 1));
});

test('a deep link naming another member entry reveals nothing about its day', function (): void {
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

test('a deep link without an entry highlights nothing', function (): void {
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

test('a deep link naming an unknown entry still renders the day', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['entry' => 999999]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries.data', 1)
            ->where('highlightedEntryId', null));
});

test('a deep link naming another member entry reveals nothing', function (): void {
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
            ->has('entries.data', 0)
            ->where('highlightedEntryId', null));
});

test('an entry whose project was removed still renders', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(function () use ($entry, $project): void {
        Task::factory()->create(['project_id' => $project->id]);

        $entry->forceFill(['task_id' => null])->save();
    });

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('entries.data.0.task', null));
});

test('the day is read with a flat number of queries however many entries it holds', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $other        = editTimeProjectFor($organization, $member, 'Linear: Platform');

    $organization->run(function () use ($project, $other, $member): void {
        foreach (range(0, 9) as $index) {
            $owner = $index % 2 === 0 ? $project : $other;
            $task  = Task::factory()->create(['project_id' => $owner->id]);

            TimeEntry::factory()->create([
                'project_id'       => $owner->id,
                'task_id'          => $task->id,
                'user_id'          => $member->id,
                'started_at'       => CarbonImmutable::parse('2026-09-15T08:00:00Z')->addHour(),
                'ended_at'         => CarbonImmutable::parse('2026-09-15T08:30:00Z')->addHour(),
                'captured_seconds' => 1800,
                'tracked_seconds'  => 1800,
            ]);
        }
    });

    actingAs($member);

    $queries = capturedQueries(function () use ($organization): void {
        $this->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
            ->get(editTimeUrl($organization))->assertOk();
    });

    expect(queriesTouching($queries, 'time_entries'))->toBe(5)
        ->and(queriesTouching($queries, '"tasks"'))->toBeLessThanOrEqual(2)
        ->and(queriesTouching($queries, 'from `projects`'))->toBe(3);
});

test('the entries of a long day are split into pages', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    foreach (range(0, 15) as $index) {
        $started = CarbonImmutable::parse('2026-09-15T06:00:00Z')->addHours($index);

        editTimeEntryFor(
            $organization,
            $member,
            $project,
            $started->toIso8601ZuluString(),
            $started->addMinutes(30)->toIso8601ZuluString(),
        );
    }

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries.data', 15)
            ->where('entries.total', 16)
            ->where('entries.current_page', 1)
            ->where('entries.last_page', 2)
            ->where('entries.data.0.startedAt', '2026-09-15T06:00:00.000Z'));

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries.data', 1)
            ->where('entries.current_page', 2)
            ->where('entries.data.0.startedAt', '2026-09-15T21:00:00.000Z'));
});

test('the summary and the timeline cover the whole day, not only the page it opens on', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    foreach (range(0, 15) as $index) {
        $started = CarbonImmutable::parse('2026-09-15T06:00:00Z')->addHours($index);

        editTimeEntryFor(
            $organization,
            $member,
            $project,
            $started->toIso8601ZuluString(),
            $started->addMinutes(30)->toIso8601ZuluString(),
        );
    }

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries.data', 15)
            ->has('timeline', 16)
            ->where('summary.trackedSeconds', 16 * 1800)
            ->where('summary.startedAt', '2026-09-15T06:00:00.000Z')
            ->where('summary.finishedAt', '2026-09-15T21:30:00.000Z'));
});

test('every timeline band is labeled with its project name', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);
    $other        = editTimeProjectFor($organization, $member, 'Linear: Platform');

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');
    editTimeEntryFor($organization, $member, $other, '2026-09-15T11:00:00Z', '2026-09-15T12:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('timeline.0.label', 'Notion: DevSquad')
            ->where('timeline.1.label', 'Linear: Platform'));
});

test('an entry left with no counted time stays on the timeline flagged as not counting and leaves the day bounds alone', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T08:00:00Z', '2026-09-15T09:00:00Z')->update(['tracked_seconds' => 0]);
    editTimeEntryFor($organization, $member, $project, '2026-09-15T10:00:00Z', '2026-09-15T11:00:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T12:00:00Z', '2026-09-15T13:00:00Z')->update(['tracked_seconds' => 0]);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('timeline', 3)
            ->where('timeline.0.countsTime', false)
            ->where('timeline.1.countsTime', true)
            ->where('timeline.2.countsTime', false)
            ->where('summary.startedAt', '2026-09-15T10:00:00.000Z')
            ->where('summary.finishedAt', '2026-09-15T11:00:00.000Z'));
});

test('a deep link opens the page holding the entry it names', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entries = [];

    foreach (range(0, 15) as $index) {
        $started = CarbonImmutable::parse('2026-09-15T06:00:00Z')->addHours($index);

        $entries[] = editTimeEntryFor(
            $organization,
            $member,
            $project,
            $started->toIso8601ZuluString(),
            $started->addMinutes(30)->toIso8601ZuluString(),
        );
    }

    $last = end($entries);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['entry' => $last->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('highlightedEntryId', $last->id)
            ->where('entries.current_page', 2)
            ->where('entries.data.0.id', $last->id));
});

test('the stretches of the day no entry covers are listed as not working', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T10:00:00Z', '2026-09-15T11:00:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T13:00:00Z', '2026-09-15T14:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('notWorking', 3)
            ->where('notWorking.0.startedAt', '2026-09-15T00:00:00.000Z')
            ->where('notWorking.0.endedAt', '2026-09-15T10:00:00.000Z')
            ->where('notWorking.0.seconds', 36000)
            ->where('notWorking.1.startedAt', '2026-09-15T11:00:00.000Z')
            ->where('notWorking.1.endedAt', '2026-09-15T13:00:00.000Z')
            ->where('notWorking.1.seconds', 7200)
            ->where('notWorking.2.startedAt', '2026-09-15T14:00:00.000Z')
            ->where('notWorking.2.endedAt', '2026-09-16T00:00:00.000Z'));
});

test('entries that touch each other leave no stretch between them', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T00:00:00Z', '2026-09-15T12:00:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T12:00:00Z', '2026-09-16T00:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->has('notWorking', 0));
});

test('a day without entries lists the whole day as a not working stretch', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('notWorking', 1)
            ->where('notWorking.0.startedAt', '2026-09-15T00:00:00.000Z')
            ->where('notWorking.0.endedAt', '2026-09-16T00:00:00.000Z')
            ->where('notWorking.0.seconds', 86400));
});

test('a day without entries lists today as not working up to the present moment', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-15T12:00:00Z'));

    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('notWorking', 1)
            ->where('notWorking.0.startedAt', '2026-09-15T00:00:00.000Z')
            ->where('notWorking.0.endedAt', '2026-09-15T12:00:00.000Z')
            ->where('notWorking.0.seconds', 43200));
});

test('a future day cannot be opened, so no not working stretch lies in the future', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-15T12:00:00Z'));

    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-16'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('date', '2026-09-15')
            ->has('notWorking', 1)
            ->where('notWorking.0.endedAt', '2026-09-15T12:00:00.000Z'));
});

test('a day without entries starts its not working stretch where the previous day entry ends', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-14T22:00:00Z', '2026-09-15T03:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries.data', 0)
            ->has('notWorking', 1)
            ->where('notWorking.0.startedAt', '2026-09-15T03:00:00.000Z')
            ->where('notWorking.0.endedAt', '2026-09-16T00:00:00.000Z'));
});

test('a day an entry from the previous day covers entirely lists no not working stretch', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-14T22:00:00Z', '2026-09-16T02:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries.data', 0)
            ->has('notWorking', 0));
});

test('an entry added inside the not working stretch of an empty day leaves the rest as not working', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    actingAs($member)
        ->post(timeEntryStoreUrl($organization), timeEntryStorePayload($project))
        ->assertSessionHasNoErrors();

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries.data', 1)
            ->has('notWorking', 2)
            ->where('notWorking.0.startedAt', '2026-09-15T00:00:00.000Z')
            ->where('notWorking.0.endedAt', '2026-09-15T13:00:00.000Z')
            ->where('notWorking.1.startedAt', '2026-09-15T14:30:00.000Z')
            ->where('notWorking.1.endedAt', '2026-09-16T00:00:00.000Z'));
});

test('an empty day long before the member joined still lists the whole day as not working', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2020-01-10'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('date', '2020-01-10')
            ->has('notWorking', 1)
            ->where('notWorking.0.startedAt', '2020-01-10T00:00:00.000Z')
            ->where('notWorking.0.endedAt', '2020-01-11T00:00:00.000Z'));
});

test('the not working stretch of today stops at the present moment', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-15T12:00:00Z'));

    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('notWorking', 2)
            ->where('notWorking.1.startedAt', '2026-09-15T10:00:00.000Z')
            ->where('notWorking.1.endedAt', '2026-09-15T12:00:00.000Z')
            ->where('notWorking.1.seconds', 7200));
});

test('a not working stretch is listed with the page holding the entry that follows it', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    foreach (range(0, 15) as $index) {
        $started = CarbonImmutable::parse('2026-09-15T06:00:00Z')->addHours($index);

        editTimeEntryFor(
            $organization,
            $member,
            $project,
            $started->toIso8601ZuluString(),
            $started->addMinutes(30)->toIso8601ZuluString(),
        );
    }

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('notWorking', 15)
            ->where('notWorking.0.startedAt', '2026-09-15T00:00:00.000Z')
            ->where('notWorking.14.startedAt', '2026-09-15T19:30:00.000Z'));

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['page' => 2]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('notWorking', 2)
            ->where('notWorking.0.startedAt', '2026-09-15T20:30:00.000Z')
            ->where('notWorking.1.startedAt', '2026-09-15T21:30:00.000Z')
            ->where('notWorking.1.endedAt', '2026-09-16T00:00:00.000Z'));
});

test('a running entry keeps the rest of the day from looking untracked', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-09-15T12:00:00Z'));

    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', null);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('notWorking', 1)
            ->where('notWorking.0.startedAt', '2026-09-15T00:00:00.000Z')
            ->where('notWorking.0.endedAt', '2026-09-15T09:00:00.000Z'));
});

test('a page beyond the last one opens the last page instead', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    foreach (range(0, 15) as $index) {
        $started = CarbonImmutable::parse('2026-09-15T06:00:00Z')->addHours($index);

        editTimeEntryFor(
            $organization,
            $member,
            $project,
            $started->toIso8601ZuluString(),
            $started->addMinutes(30)->toIso8601ZuluString(),
        );
    }

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['page' => 99]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('entries.current_page', 2)
            ->has('entries.data', 1)
            ->has('notWorking', 2));
});

test('a page that is not a number does not break the day', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['page' => 'abc']))
        ->assertOk();
});

test('an entry running into the day is not mistaken for untracked time', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-14T23:00:00Z', '2026-09-15T01:00:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('notWorking.0.startedAt', '2026-09-15T01:00:00.000Z'));
});

test('overlapping entries do not invent a stretch between them', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z');
    editTimeEntryFor($organization, $member, $project, '2026-09-15T10:00:00Z', '2026-09-15T11:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('notWorking', 2)
            ->where('notWorking.0.endedAt', '2026-09-15T09:00:00.000Z')
            ->where('notWorking.1.startedAt', '2026-09-15T12:00:00.000Z'));
});

test('changing the day leaves the deep linked entry and the page number behind', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-16T09:00:00Z', '2026-09-16T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-16'])
        ->from(editTimeUrl($organization, ['entry' => $entry->id, 'page' => 2]))
        ->put(editTimeDayUrl($organization), ['date' => '2026-09-15'])
        ->assertRedirect(editTimeUrl($organization));
});

test('the day the previous one was changed to is the one that opens', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-16T09:00:00Z', '2026-09-16T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-16'])
        ->from(editTimeUrl($organization, ['entry' => $entry->id]))
        ->put(editTimeDayUrl($organization), ['date' => '2026-09-15'])
        ->assertRedirect(editTimeUrl($organization));

    actingAs($member)
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('date', '2026-09-15')
            ->where('highlightedEntryId', null));
});

test('the member stored timezone decides which entries belong to the viewed day', function (): void {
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
            ->has('entries.data', 1)
            ->where('entries.data.0.id', $lateEvening->id));

    $member->update(['timezone' => 'UTC']);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->has('entries.data', 0));
});

test('a member with no stored timezone falls back to UTC and is told so', function (): void {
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

test('an unusable stored timezone falls back to UTC instead of failing', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    $member->forceFill(['timezone' => 'Mars/Olympus_Mons'])->save();

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('timezone', 'UTC'));
});

test('a member picks their timezone and it sticks', function (): void {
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

test('an unusable timezone is refused', function (): void {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'UTC']);
    $organization = $member->currentOrganization;

    actingAs($member)
        ->put(route('time.timezone.update', ['organization' => $organization->slug]), [
            'timezone' => 'Mars/Olympus_Mons',
        ])
        ->assertSessionHasErrors('timezone');

    expect($member->fresh()->timezone)->toBe('UTC');
});

test('the latest adjustment reason is shown on the row', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(function () use ($entry, $member): void {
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
        ->assertInertia(fn(Assert $page) => $page->where('entries.data.0.reason', 'Wrong project'));
});

test('the page lists the member live projects with their tasks', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $organization->run(function () use ($project, $member): void {
        Task::factory()->create(['project_id' => $project->id, 'title' => 'Claude Design']);

        $archived = Project::factory()->create(['archived_at' => now()]);
        DB::table('project_user')->insert([
            'organization_id' => $archived->organization_id,
            'project_id'      => $archived->id,
            'user_id'         => $member->id,
            'created_at'      => now(),
            'updated_at'      => now(),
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

test('a soft deleted entry no longer appears on the day', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    $organization->run(fn() => $entry->delete());

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->has('entries.data', 0));
});

test('a page asked for explicitly wins over the deep linked entry', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entries = [];

    foreach (range(0, 15) as $index) {
        $started = CarbonImmutable::parse('2026-09-15T06:00:00Z')->addHours($index);

        $entries[] = editTimeEntryFor(
            $organization,
            $member,
            $project,
            $started->toIso8601ZuluString(),
            $started->addMinutes(30)->toIso8601ZuluString(),
        );
    }

    $first = $entries[0];

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['entry' => $first->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('entries.current_page', 1));

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['entry' => $first->id, 'page' => 2]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('entries.current_page', 2)
            ->where('highlightedEntryId', $first->id)
            ->has('entries.data', 1));
});

test('an entry changed by somebody else names who changed it, on the owner own page', function (): void {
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
                ->where('entries.data.0.reason', 'Corrected after standup')
                ->where('entries.data.0.changedBy.name', 'Ada Admin')
                ->where('entries.data.0.changedBy.id', $admin->id)
        );
});

test('an entry the owner changed themselves carries no attribution', function (): void {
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
                ->where('entries.data.0.reason', 'Fixed it myself')
                ->where('entries.data.0.changedBy', null)
        );
});

test('the page offers live jira tasks with their key and shows the key on entries', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    [$live, $ordinary] = $organization->run(function () use ($project) {
        $jiraTask = JiraTask::factory()->for(JiraProject::factory()->linkedTo($project))->create(['key' => 'MOB-1', 'name' => 'Login screen']);

        Task::factory()->retiredFromJira()->create(['project_id' => $project->id, 'title' => 'Done issue']);

        return [
            Task::factory()->fromJira($jiraTask)->create(['project_id' => $project->id]),
            Task::factory()->create(['project_id' => $project->id, 'title' => 'Ordinary task']),
        ];
    });

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z', $live);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('projects.0.tasks', [
                ['id' => $live->id, 'title' => 'Login screen', 'jiraKey' => 'MOB-1'],
                ['id' => $ordinary->id, 'title' => 'Ordinary task', 'jiraKey' => null],
            ])
            ->where('entries.data.0.task.jiraKey', 'MOB-1'));
});

test('a running entry has no screenshot outside it', function (): void {
    $organization = User::factory()->withOrganization()->create()->currentOrganization;
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $entry = TimeEntry::factory()->forUser($member->id)->create(['started_at' => now()->subHour(), 'ended_at' => null]);
        Screenshot::factory()->create(['time_entry_id' => $entry->id, 'captured_at' => now()->subHours(2)]);

        expect(app(CountScreenshotsOutsideEntry::class)->handle($entry))->toBe(0);
    });
});
