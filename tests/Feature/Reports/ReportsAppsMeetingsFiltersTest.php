<?php

declare(strict_types = 1);

use App\Models\Project;
use Carbon\CarbonImmutable;
use Tests\Support\AppsMeetings;

beforeEach(function (): void {
    ['owner' => $this->owner, 'organization' => $this->organization, 'project' => $this->apollo] = reportsOrganization();

    $this->borealis = $this->organization->run(fn() => Project::factory()->create(['name' => 'Borealis']));
    $this->ana      = reportsMember($this->organization, 'Ana Silva');
    $this->bruno    = reportsMember($this->organization, 'Bruno Costa');

    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 3600, ['project_id' => $this->apollo->id]);
    userDashboardEntry($this->organization, $this->ana, CarbonImmutable::parse('2026-10-22 08:00:00', 'UTC'), 3600, ['project_id' => $this->borealis->id]);
    userDashboardEntry($this->organization, $this->bruno, CarbonImmutable::parse('2026-10-21 08:00:00', 'UTC'), 7200, ['project_id' => $this->borealis->id]);

    AppsMeetings::recordMeeting($this->organization, $this->ana, '2026-10-21 08:10:00', 30, $this->apollo);
    AppsMeetings::recordMeeting($this->organization, $this->bruno, '2026-10-21 08:10:00', 60, $this->borealis);

    $this->query = ['period' => 'this-month'];
});

test('the person filter limits the rows and the totals', function (): void {
    $meetings = AppsMeetings::payload($this->owner, [...$this->query, 'person' => [$this->ana->id]])['meetings'];

    expect(array_column($meetings['rows'], 'name'))->toBe(['Ana Silva'])
        ->and($meetings['total']['meetingSeconds'])->toBe(1800)
        ->and($meetings['total']['trackedSeconds'])->toBe(7200);
});

test('the team filter limits the rows to that role', function (): void {
    $meetings = AppsMeetings::payload($this->owner, [...$this->query, 'team' => ['owner']])['meetings'];

    expect(array_column($meetings['rows'], 'name'))->toBe(['Olivia Owner']);
});

test('the project filter lists only people who tracked on it and counts only their time on it', function (): void {
    $payload = AppsMeetings::payload($this->owner, [...$this->query, 'project' => [$this->apollo->id]]);

    $rows = collect($payload['meetings']['rows']);

    expect($rows->pluck('name')->all())->toBe(['Ana Silva'])
        ->and($rows->first())->toMatchArray(['meetingSeconds' => 1800, 'trackedSeconds' => 3600, 'sharePercent' => 50])
        ->and($payload['peopleCount'])->toBe(1);
});

test('a project filter leaves out the meeting minutes of sessions on other projects', function (): void {
    $payload = AppsMeetings::payload($this->owner, [...$this->query, 'project' => [$this->borealis->id]]);

    $rows = collect($payload['meetings']['rows'])->keyBy('name');

    expect($rows['Ana Silva']['meetingSeconds'])->toBe(0)
        ->and($rows['Bruno Costa']['meetingSeconds'])->toBe(3600);
});

test('the period limits the tracked time', function (): void {
    $payload = AppsMeetings::payload($this->owner, ['period' => 'yesterday']);

    expect($payload['meetings']['total']['trackedSeconds'])->toBe(0);
});

test('a deactivated member is not listed', function (): void {
    $this->organization->users()->updateExistingPivot($this->bruno->id, ['deactivated_at' => now()]);

    $names = array_column(AppsMeetings::payload($this->owner, $this->query)['meetings']['rows'], 'name');

    expect($names)->not->toContain('Bruno Costa')->toContain('Ana Silva');
});
