<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Screenshot;
use App\Models\TimeEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function timeRangeCapture(Organization $organization, User $member, string $capturedAt): Screenshot
{
    return $organization->run(function () use ($member, $capturedAt): Screenshot {
        $entry = TimeEntry::factory()->forUser($member->id)->lasting(600)->onDay(CarbonImmutable::parse($capturedAt))->create();

        return Screenshot::factory()->create(['time_entry_id' => $entry->id, 'captured_at' => $capturedAt]);
    });
}

test('from and to narrow the day to that window in the member timezone', function (): void {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/Sao_Paulo']);
    $organization = $member->currentOrganization;

    timeRangeCapture($organization, $member, '2026-10-19T16:00:00Z');
    $first = timeRangeCapture($organization, $member, '2026-10-19T16:10:00Z');
    $last  = timeRangeCapture($organization, $member, '2026-10-19T17:30:00Z');
    timeRangeCapture($organization, $member, '2026-10-19T17:40:00Z');

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'day', 'date' => '2026-10-19', 'from' => '13:10', 'to' => '14:40']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 2)
            ->where('captures.data.0.id', $last->id)
            ->where('captures.data.1.id', $first->id)
            ->where('filterCounts.all', 2)
            ->where('timeWindow', ['from' => '13:10', 'to' => '14:40'])
            ->where('rangeStart', '2026-10-19')
            ->where('rangeEnd', '2026-10-19'));
});

test('the offset picks the right hour when the clocks go back', function (string $offset, string $kept, string $skipped): void {
    $member       = User::factory()->withOrganization()->create(['timezone' => 'America/New_York']);
    $organization = $member->currentOrganization;

    $capture = timeRangeCapture($organization, $member, $kept);
    timeRangeCapture($organization, $member, $skipped);

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'day', 'date' => '2026-11-01', 'from' => '01:00', 'to' => '01:20', 'offset' => $offset]))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 1)
            ->where('captures.data.0.id', $capture->id)
            ->where('timeWindow', ['from' => '01:00', 'to' => '01:20', 'offset' => $offset]));
})->with([
    'first 01:00 (EDT)'  => ['-04:00', '2026-11-01T05:10:00Z', '2026-11-01T06:10:00Z'],
    'second 01:00 (EST)' => ['-05:00', '2026-11-01T06:10:00Z', '2026-11-01T05:10:00Z'],
]);

test('without from and to the whole day is shown', function (): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    timeRangeCapture($organization, $member, '2026-10-19T08:00:00Z');
    timeRangeCapture($organization, $member, '2026-10-19T13:30:00Z');
    timeRangeCapture($organization, $member, '2026-10-19T23:50:00Z');

    actingAs($member)
        ->get(screencastsUrl($organization, ['view' => 'day', 'date' => '2026-10-19']))
        ->assertOk()
        ->assertInertia(fn(Assert $page) => $page
            ->has('captures.data', 3)
            ->where('timeWindow', null));
});

test('an invalid time window is rejected', function (array $query, string $field): void {
    $member       = User::factory()->withOrganization()->create();
    $organization = $member->currentOrganization;

    actingAs($member)
        ->get(screencastsUrl($organization, ['date' => '2026-10-19', ...$query]))
        ->assertSessionHasErrors($field);
})->with([
    'from without to'    => [['view' => 'day', 'from' => '13:10'], 'to'],
    'to without from'    => [['view' => 'day', 'to' => '14:40'], 'from'],
    'to before from'     => [['view' => 'day', 'from' => '14:40', 'to' => '13:10'], 'to'],
    'bad format'         => [['view' => 'day', 'from' => '1pm', 'to' => '14:40'], 'from'],
    'with the week view' => [['view' => 'week', 'from' => '13:10', 'to' => '14:40'], 'from'],
    'bad offset'         => [['view' => 'day', 'from' => '13:10', 'to' => '14:40', 'offset' => 'Europe/Paris'], 'offset'],
]);
