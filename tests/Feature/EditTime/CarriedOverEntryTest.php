<?php

declare(strict_types = 1);

use App\Http\Requests\TimeEntries\ShowDayRequest;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

test('a finished entry that crosses into the day is shown as a read-only carried-over row', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-14T23:00:00Z', '2026-09-15T07:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('carriedOver.id', $entry->id)
            ->where('carriedOver.startedAt', '2026-09-14T23:00:00.000Z')
            ->where('carriedOver.endedAt', '2026-09-15T07:00:00.000Z')
            ->where('carriedOver.label', 'Notion: DevSquad')
            ->where('carriedOver.previousDate', '2026-09-14')
            ->where('notWorking.0.startedAt', '2026-09-15T07:00:00.000Z'));
});

test('the carried-over entry is left out of the viewed day totals and entries', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-14T23:00:00Z', '2026-09-15T07:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('entries.data', 0)
            ->where('summary.trackedSeconds', 0)
            ->where('summary.startedAt', null)
            ->where('summary.finishedAt', null)
            ->has('timeline', 0));
});

test('the day the entry started still counts its whole time', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-14T23:00:00Z', '2026-09-15T07:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-14'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('carriedOver', null)
            ->has('entries.data', 1)
            ->where('summary.startedAt', '2026-09-14T23:00:00.000Z')
            ->where('summary.finishedAt', '2026-09-15T07:00:00.000Z'));
});

test('an entry that started and ended on the same day is not carried over', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-15T09:00:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('carriedOver', null));
});

test('a running entry crossing midnight is not carried over', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-14T23:00:00Z', null);

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('carriedOver', null));
});

test('an entry that ends after the viewed day is out of scope and not carried over', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    editTimeEntryFor($organization, $member, $project, '2026-09-14T22:00:00Z', '2026-09-16T02:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page->where('carriedOver', null));
});

test('the carried-over row carries the entry id so its link opens the start day highlighted', function () {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-14T23:00:00Z', '2026-09-15T07:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization, ['entry' => $entry->id]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('date', '2026-09-14')
            ->where('highlightedEntryId', $entry->id)
            ->where('entries.data.0.id', $entry->id));
});

test('the day boundary follows the viewed member timezone', function () {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $member->currentOrganization;
    $project      = editTimeProjectFor($organization, $member);

    // 02:30Z on the 15th is 23:30 on the 14th in America/Sao_Paulo (UTC-3), ending 10:00Z = 07:00 local on the 15th.
    $entry = editTimeEntryFor($organization, $member, $project, '2026-09-15T02:30:00Z', '2026-09-15T10:00:00Z');

    actingAs($member)
        ->withSession([ShowDayRequest::SESSION_KEY => '2026-09-15'])
        ->get(editTimeUrl($organization))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->where('carriedOver.id', $entry->id)
            ->where('carriedOver.previousDate', '2026-09-14'));
});
