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

test('reports open on last week by default', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization))
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', 'last-week')
            ->where('tab', 'overview')
            ->where('window', ['startDate' => '2026-10-19', 'endDate' => '2026-10-25', 'isSingleDay' => false]));
});

test('each preset resolves to the expected window and never ends after today', function (string $period, string $startDate, string $endDate) {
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

test('this week is a single day on a monday', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-26 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, ['period' => 'this-week']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('window', ['startDate' => '2026-10-26', 'endDate' => '2026-10-26', 'isSingleDay' => true]));
});

test('this month is a single day on the first', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-01 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, ['period' => 'this-month']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('window', ['startDate' => '2026-11-01', 'endDate' => '2026-11-01', 'isSingleDay' => true]));
});

test('the viewer timezone decides which day is today', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 02:00:00', 'UTC'));

    actingAs($user = reportsOwner('America/Sao_Paulo'))
        ->get(reportsUrl($user->currentOrganization, ['period' => 'this-week']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('timezone', 'America/Sao_Paulo')
            ->where('window.endDate', '2026-10-28'));
});

test('time tracked after today is not counted', function () {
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

test('a custom range replaces the preset', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, ['period' => 'this-week', 'start' => '2026-10-05', 'end' => '2026-10-09']))
        ->assertInertia(fn(Assert $page) => $page
            ->where('period', null)
            ->where('window', ['startDate' => '2026-10-05', 'endDate' => '2026-10-09', 'isSingleDay' => false]));
});

test('a custom range of up to 31 days is accepted', function () {
    $this->travelTo(CarbonImmutable::parse('2026-11-04 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, ['start' => '2026-10-01', 'end' => '2026-10-31']))
        ->assertInertia(fn(Assert $page) => $page->where('window.startDate', '2026-10-01')->where('window.endDate', '2026-10-31'));
});

test('invalid custom ranges are rejected', function (array $range, string $field) {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsUrl($user->currentOrganization, $range))
        ->assertInvalid([$field]);
})->with([
    'end before start'  => [['start' => '2026-10-09', 'end' => '2026-10-05'], 'start'],
    'longer than 31'    => [['start' => '2026-09-01', 'end' => '2026-10-02'], 'end'],
    'ends after today'  => [['start' => '2026-10-28', 'end' => '2026-10-30'], 'end'],
    'start without end' => [['start' => '2026-10-05'], 'end'],
    'not a date'        => [['start' => '05/10/2026', 'end' => '2026-10-09'], 'start'],
]);

test('the export follows a custom range', function () {
    $this->travelTo(CarbonImmutable::parse('2026-10-29 15:00:00', 'UTC'));

    actingAs($user = reportsOwner())
        ->get(reportsExportUrl($user->currentOrganization, 'hours-by-day', ['start' => '2026-10-05', 'end' => '2026-10-07']))
        ->assertOk()
        ->assertDownload('chronos-hours-by-day-2026-10-05-2026-10-07.csv');
});
