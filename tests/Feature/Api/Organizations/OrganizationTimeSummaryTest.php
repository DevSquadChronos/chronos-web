<?php

declare(strict_types = 1);

use App\Models\Activity;
use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\TrackingSession;
use App\Models\User;
use Illuminate\Support\Carbon;

/** @param array<int, array<string, string>> $periods */
function timeSummaryUrl(Organization | string $organization, array $periods = []): string
{
    $slug = $organization instanceof Organization ? $organization->slug : $organization;
    $url  = "/api/organizations/{$slug}/time-summary";

    return $periods === [] ? $url : $url . '?' . http_build_query(['periods' => $periods]);
}

/** @return array<string, string> */
function period(string $key, string $from, string $to): array
{
    return [
        'key'  => $key,
        'from' => Carbon::parse($from)->utc()->format('Y-m-d\TH:i:s.v\Z'),
        'to'   => Carbon::parse($to)->utc()->format('Y-m-d\TH:i:s.v\Z'),
    ];
}

function summaryTimeEntry(User $user, string $startedAt, int $seconds): void
{
    $project = Project::factory()->create();
    $task    = Task::factory()->create(['project_id' => $project->id]);
    $start   = Carbon::parse($startedAt);

    TimeEntry::factory()->forUser($user->id)->create([
        'project_id'       => $project->id,
        'task_id'          => $task->id,
        'started_at'       => $start,
        'ended_at'         => $start->copy()->addSeconds($seconds),
        'captured_seconds' => $seconds,
        'tracked_seconds'  => $seconds,
    ]);
}

test('the caller gets their own total for each window asked for', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        summaryTimeEntry($member, '2026-09-22T12:00:00Z', 900);
        summaryTimeEntry($member, '2026-09-22T15:30:00Z', 1500);
        summaryTimeEntry($member, '2026-09-18T09:00:00Z', 3600);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
        period('week', '2026-09-21T00:00:00Z', '2026-09-28T00:00:00Z'),
        period('previous_week', '2026-09-14T00:00:00Z', '2026-09-21T00:00:00Z'),
    ]));

    $response->assertOk();
    $response->assertJsonPath('summary.today', 2400);
    $response->assertJsonPath('summary.week', 2400);
    $response->assertJsonPath('summary.previous_week', 3600);
});

test('a window with nothing recorded returns zero rather than a missing key', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('month', '2026-09-01T00:00:00Z', '2026-10-01T00:00:00Z'),
    ]));

    $response->assertOk();
    $response->assertJsonPath('summary.month', 0);
});

test('a window that ends in the future is accepted', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->travelTo(Carbon::parse('2026-09-22T12:00:00Z'));

    $organization->run(function () use ($member): void {
        summaryTimeEntry($member, '2026-09-22T09:00:00Z', 1800);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
    ]));

    $response->assertOk();
    $response->assertJsonPath('summary.today', 1800);
});

test('the window is half open, so a boundary second is never counted twice', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        summaryTimeEntry($member, '2026-09-22T00:00:00Z', 60);
        summaryTimeEntry($member, '2026-09-23T00:00:00Z', 300);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
    ]));

    $response->assertOk();
    $response->assertJsonPath('summary.today', 60);
});

test('another member time in the same organization is excluded', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    $organization->run(function () use ($member, $colleague): void {
        summaryTimeEntry($member, '2026-09-22T10:00:00Z', 600);
        summaryTimeEntry($colleague, '2026-09-22T10:00:00Z', 9000);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
    ]));

    $response->assertOk();
    $response->assertJsonPath('summary.today', 600);
});

test('a non-member is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($outsider))->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
    ]));

    $response->assertStatus(403);
});

test('an unknown organization slug is refused', function (): void {
    $member = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl('not-a-real-slug', [
        period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
    ]));

    $response->assertStatus(404);
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();

    $response = $this->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
    ]));

    $response->assertStatus(401);
});

test('periods are required', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization));

    $response->assertStatus(422);
});

test('an unknown period key is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('yesterday', '2026-09-21T00:00:00Z', '2026-09-22T00:00:00Z'),
    ]));

    $response->assertStatus(422);
});

test('a duplicated period key is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
        period('today', '2026-09-21T00:00:00Z', '2026-09-22T00:00:00Z'),
    ]));

    $response->assertStatus(422);
});

test('a window that ends before it starts is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-23T00:00:00Z', '2026-09-22T00:00:00Z'),
    ]));

    $response->assertStatus(422);
});

test('a window spanning more than 45 days is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('month', '2026-06-01T00:00:00Z', '2026-09-01T00:00:00Z'),
    ]));

    $response->assertStatus(422);
});

test('a timestamp that is not an ISO 8601 instant is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        ['key' => 'today', 'from' => '2026-09-22', 'to' => '2026-09-23'],
    ]));

    $response->assertStatus(422);
});

test('a refused request never queries the tenant time entries table', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $queries = capturedQueries(function () use ($outsider, $organization): void {
        $this->withHeaders(tokenHeaderFor($outsider))
            ->getJson(timeSummaryUrl($organization, [
                period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
            ]))
            ->assertStatus(403);
    });

    expect(queriesTouching($queries, 'time_entries'))->toBe(0);
});

test('each window also carries the idle and manual seconds the dashboard shows', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        summaryTimeEntry($member, '2026-09-22T12:00:00Z', 600);

        $manual = TimeEntry::query()->sole();
        $manual->forceFill(['manually_adjusted_at' => now()])->save();
        TimeEntryAdjustment::factory()->created()->create(['time_entry_id' => $manual->id]);

        $session = TrackingSession::factory()->create([
            'user_id' => $member->id,
            'task_id' => $manual->task_id,
        ]);

        Activity::query()->create([
            'tracking_session_id'       => $session->id,
            'mouse_activity_percent'    => 25,
            'keyboard_activity_percent' => 0,
            'captured_at'               => Carbon::parse('2026-09-22T12:05:00Z'),
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
        period('week', '2026-09-21T00:00:00Z', '2026-09-28T00:00:00Z'),
        period('previous_week', '2026-09-14T00:00:00Z', '2026-09-21T00:00:00Z'),
    ]) . '&with_activity=1');

    $response->assertOk();
    $response->assertJsonPath('summary.today', 600);
    $response->assertJsonPath('activity.today.tracked_seconds', 600);
    $response->assertJsonPath('activity.today.idle_seconds', 45);
    $response->assertJsonPath('activity.today.manual_seconds', 600);
    $response->assertJsonPath('activity.week.idle_seconds', 45);
    $response->assertJsonMissingPath('activity.previous_week');
});

test('the measured window is the asked instants whatever the organization and member timezones', function (): void {
    $organization = Organization::factory()->create();
    $organization->forceFill(['timezone' => 'America/Sao_Paulo'])->save();
    $member = activeMemberOf($organization);
    $member->forceFill(['timezone' => 'Pacific/Kiritimati'])->save();

    $organization->run(function () use ($member): void {
        summaryTimeEntry($member, '2026-09-22T02:00:00Z', 300);
        summaryTimeEntry($member, '2026-09-22T12:00:00Z', 600);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('today', '2026-09-22T03:00:00Z', '2026-09-23T03:00:00Z'),
    ]) . '&with_activity=1');

    $response->assertOk();
    $response->assertJsonPath('summary.today', 600);
    $response->assertJsonPath('activity.today.tracked_seconds', 600);
});

test('activity is only measured when asked for', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $queries = capturedQueries(function () use ($member, $organization): void {
        $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
            period('today', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'),
        ]))->assertOk()->assertJsonMissingPath('activity');
    });

    expect(queriesTouching($queries, 'activities'))->toBe(0);
});

test('activity is an empty object when no measured period is asked for', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('previous_week', '2026-09-14T00:00:00Z', '2026-09-21T00:00:00Z'),
    ]) . '&with_activity=1');

    $response->assertOk();
    expect($response->getContent())->toContain('"activity":{}');
});

test('with_activity=0 measures nothing', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->withHeaders(tokenHeaderFor($member))->getJson(timeSummaryUrl($organization, [
        period('month', '2026-09-01T00:00:00Z', '2026-10-01T00:00:00Z'),
    ]) . '&with_activity=0')
        ->assertOk()
        ->assertJsonMissingPath('activity');
});
