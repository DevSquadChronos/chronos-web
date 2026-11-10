<?php

declare(strict_types = 1);

use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

function reportsOwner(string $timezone = 'UTC'): User
{
    return User::factory()->withOrganization(role: DefaultOrganizationRoles::OWNER)->create(['timezone' => $timezone]);
}

test('reports open on last week by default', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', 'last-week')
            ->where('tab', 'overview')
            ->where('window', ['startDate' => '2026-10-19', 'endDate' => '2026-10-25', 'isSingleDay' => false]));
});

test('each preset resolves to the expected window and never ends after today', function (string $period, string $startDate, string $endDate): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, ['period' => $period]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', $period)
            ->where('window', ['startDate' => $startDate, 'endDate' => $endDate, 'isSingleDay' => $startDate === $endDate]));
})->with([
    'yesterday'  => ['yesterday', '2026-10-28', '2026-10-28'],
    'this week'  => ['this-week', '2026-10-26', '2026-10-29'],
    'last week'  => ['last-week', '2026-10-19', '2026-10-25'],
    'this month' => ['this-month', '2026-10-01', '2026-10-29'],
]);

test('this week is a single day on a monday', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-26 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, ['period' => 'this-week']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('window', ['startDate' => '2026-10-26', 'endDate' => '2026-10-26', 'isSingleDay' => true]));
});

test('this month is a single day on the first', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, ['period' => 'this-month']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('window', ['startDate' => '2026-11-01', 'endDate' => '2026-11-01', 'isSingleDay' => true]));
});

test('the viewer timezone decides which day is today', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 02:00:00', 'UTC'));

    actingAs($user = reportsOwner('America/Sao_Paulo'))
        ->get(reportsUrl($user->currentOrganization, ['period' => 'this-week']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timezone', 'America/Sao_Paulo')
            ->where('window.endDate', '2026-10-28'));
});

test('time tracked after today is not counted', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    $user         = reportsOwner();
    $organization = $user->currentOrganization;
    $project      = $organization->run(fn() => App\Models\Project::factory()->create());

    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-29 10:00:00', 'UTC'), 600, ['project_id' => $project->id]);
    userDashboardEntry($organization, $user, CarbonImmutable::parse('2026-10-30 10:00:00', 'UTC'), 600, ['project_id' => $project->id]);

    actingAs($user)
        ->get(reportsUrl($organization, ['period' => 'this-week', 'project' => [$project->id]]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('window.endDate', '2026-10-29')
            ->where('hasPeople', true));
});

test('a custom range keeps its dates and is clamped to today', function (string $start, string $end, string $expectedEnd): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, ['period' => 'range', 'start' => $start, 'end' => $end]))
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', 'range')
            ->where('window', ['startDate' => $start, 'endDate' => $expectedEnd, 'isSingleDay' => $start === $expectedEnd]));
})->with([
    'past range'     => ['2026-10-05', '2026-10-12', '2026-10-12'],
    'single day'     => ['2026-10-12', '2026-10-12', '2026-10-12'],
    'ends in future' => ['2026-10-25', '2026-11-05', '2026-10-29'],
]);

test('an invalid custom range is rejected', function (array $query, string $field): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    $user = reportsOwner();

    actingAs($user)
        ->from(reportsUrl($user->currentOrganization))
        ->get(reportsUrl($user->currentOrganization, ['period' => 'range', ...$query]))
        ->assertSessionHasErrors($field);
})->with([
    'no dates'         => [[], 'start'],
    'no end'           => [['start' => '2026-10-05'], 'end'],
    'end before start' => [['start' => '2026-10-12', 'end' => '2026-10-05'], 'end'],
    'too long'         => [['start' => '2026-08-01', 'end' => '2026-10-05'], 'end'],
    'starts in future' => [['start' => '2026-11-02', 'end' => '2026-11-04'], 'start'],
    'bad format'       => [['start' => '12/10/2026', 'end' => '2026-10-12'], 'start'],
]);

test('start and end are ignored when the period is a preset', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, ['period' => 'yesterday', 'start' => '2026-01-01', 'end' => '2026-01-05']))
        ->assertInertia(fn(Assert $page) => $page->where('window.startDate', '2026-10-28'));
});

test('the export follows a custom range', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsExportUrl($user->currentOrganization, 'hours-by-day', ['period' => 'range', 'start' => '2026-10-05', 'end' => '2026-10-07']))
        ->assertOk()
        ->assertDownload('chronos-hours-by-day-2026-10-05-2026-10-07.csv');
});
