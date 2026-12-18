<?php

declare(strict_types = 1);

use App\Actions\TimeEntries\CreateTimeEntry;
use App\Actions\TimeEntries\OverwriteOverlappingEntries;
use App\Enums\TimeEntrySource;
use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/** @return TestResponse<Illuminate\Http\Response> */
function manualSpansDay(User $member): TestResponse
{
    return actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($member->currentOrganization))
        ->assertOk();
}

test('a shortened tracked interval paints no manual time', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $entry        = editTimeEntryFor($organization, $member, editTimeProjectFor($organization, $member), '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z');

    editTimeEdit($organization, $entry, $member, '2026-09-15T09:00:00Z', '2026-09-15T11:56:00Z');

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page
        ->where('timeline.0.isManuallyAdjusted', true)
        ->where('timeline.0.manualSpans', []));
});

test('a tracked interval moved without growing paints no manual time', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $entry        = editTimeEntryFor($organization, $member, editTimeProjectFor($organization, $member), '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z');

    editTimeEdit($organization, $entry, $member, '2026-09-15T10:00:00Z', '2026-09-15T13:00:00Z');

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page->where('timeline.0.manualSpans', []));
});

test('a tracked interval extended at its end paints only the added stretch', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $entry        = editTimeEntryFor($organization, $member, editTimeProjectFor($organization, $member), '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z');

    editTimeEdit($organization, $entry, $member, '2026-09-15T09:00:00Z', '2026-09-15T12:30:00Z');

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page->where('timeline.0.manualSpans', [
        ['startedAt' => '2026-09-15T12:00:00.000Z', 'endedAt' => '2026-09-15T12:30:00.000Z'],
    ]));
});

test('a tracked interval extended at its start paints only the added stretch', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $entry        = editTimeEntryFor($organization, $member, editTimeProjectFor($organization, $member), '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z');

    editTimeEdit($organization, $entry, $member, '2026-09-15T08:45:00Z', '2026-09-15T12:00:00Z');

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page->where('timeline.0.manualSpans', [
        ['startedAt' => '2026-09-15T08:45:00.000Z', 'endedAt' => '2026-09-15T09:00:00.000Z'],
    ]));
});

test('a tracked interval moved earlier and grown paints only the time it grew by', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $entry        = editTimeEntryFor($organization, $member, editTimeProjectFor($organization, $member), '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z');

    editTimeEdit($organization, $entry, $member, '2026-09-15T08:45:00Z', '2026-09-15T11:50:00Z');

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page->where('timeline.0.manualSpans', [
        ['startedAt' => '2026-09-15T08:45:00.000Z', 'endedAt' => '2026-09-15T08:50:00.000Z'],
    ]));
});

test('a tracked interval extended at both ends paints both added stretches', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $entry        = editTimeEntryFor($organization, $member, editTimeProjectFor($organization, $member), '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z');

    editTimeEdit($organization, $entry, $member, '2026-09-15T08:45:00Z', '2026-09-15T12:15:00Z');

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page->where('timeline.0.manualSpans', [
        ['startedAt' => '2026-09-15T08:45:00.000Z', 'endedAt' => '2026-09-15T09:00:00.000Z'],
        ['startedAt' => '2026-09-15T12:00:00.000Z', 'endedAt' => '2026-09-15T12:15:00.000Z'],
    ]));
});

test('a tracked interval extended and then shortened paints as much manual time as the reports count', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $entry        = editTimeEntryFor($organization, $member, editTimeProjectFor($organization, $member), '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z');

    editTimeEdit($organization, $entry, $member, '2026-09-15T09:00:00Z', '2026-09-15T12:30:00Z');
    editTimeEdit($organization, $entry, $member, '2026-09-15T09:00:00Z', '2026-09-15T12:20:00Z');

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page->where('timeline.0.manualSpans', [
        ['startedAt' => '2026-09-15T11:50:00.000Z', 'endedAt' => '2026-09-15T12:20:00.000Z'],
    ]));
});

test('an interval added by hand is painted as manual time in full', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $organization->run(fn() => app(CreateTimeEntry::class)->handle($member, $member, [
        'started_at'     => CarbonImmutable::parse('2026-09-15T14:00:00Z'),
        'ended_at'       => CarbonImmutable::parse('2026-09-15T15:00:00Z'),
        'project_id'     => $project->id,
        'task_id'        => null,
        'new_task_title' => null,
        'reason'         => 'Forgot to start the tracker',
        'source'         => TimeEntrySource::Manual,
    ]));

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page->where('timeline.0.manualSpans', [
        ['startedAt' => '2026-09-15T14:00:00.000Z', 'endedAt' => '2026-09-15T15:00:00.000Z'],
    ]));
});

test('the tail split off a tracked interval paints only what a later edit added to it', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    editTimeEntryFor($organization, $member, editTimeProjectFor($organization, $member), '2026-09-15T09:00:00Z', '2026-09-15T12:00:00Z');

    $organization->run(fn() => app(OverwriteOverlappingEntries::class)->handle(
        $member,
        $member,
        CarbonImmutable::parse('2026-09-15T10:00:00Z'),
        CarbonImmutable::parse('2026-09-15T10:30:00Z'),
        'Lunch',
    ));
    $tail = TimeEntry::query()->where('started_at', '2026-09-15 10:30:00')->sole();
    editTimeEdit($organization, $tail, $member, '2026-09-15T10:30:00Z', '2026-09-15T12:20:00Z');

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page
        ->where('timeline.0.manualSpans', [])
        ->where('timeline.1.manualSpans', [
            ['startedAt' => '2026-09-15T12:00:00.000Z', 'endedAt' => '2026-09-15T12:20:00.000Z'],
        ]));
});

test('both parts of an interval added by hand stay painted in full after it is split', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $organization->run(fn() => app(CreateTimeEntry::class)->handle($member, $member, [
        'started_at'     => CarbonImmutable::parse('2026-09-15T09:00:00Z'),
        'ended_at'       => CarbonImmutable::parse('2026-09-15T12:00:00Z'),
        'project_id'     => $project->id,
        'task_id'        => null,
        'new_task_title' => null,
        'reason'         => 'Forgot to start the tracker',
        'source'         => TimeEntrySource::Manual,
    ]));
    $organization->run(fn() => app(OverwriteOverlappingEntries::class)->handle(
        $member,
        $member,
        CarbonImmutable::parse('2026-09-15T10:00:00Z'),
        CarbonImmutable::parse('2026-09-15T10:30:00Z'),
        'Lunch',
    ));

    manualSpansDay($member)->assertInertia(fn(Assert $page) => $page
        ->where('timeline.0.manualSpans', [
            ['startedAt' => '2026-09-15T09:00:00.000Z', 'endedAt' => '2026-09-15T10:00:00.000Z'],
        ])
        ->where('timeline.1.manualSpans', [
            ['startedAt' => '2026-09-15T10:30:00.000Z', 'endedAt' => '2026-09-15T12:00:00.000Z'],
        ]));
});
