<?php

declare(strict_types = 1);

use App\Models\Organization;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\User;
use Illuminate\Support\Carbon;

function timeEntriesUrl(Organization | string $organization, ?string $from = null, ?string $to = null): string
{
    $slug  = $organization instanceof Organization ? $organization->slug : $organization;
    $url   = "/api/organizations/{$slug}/time-entries";
    $query = array_filter([
        'from' => $from === null ? null : instantOf($from),
        'to'   => $to === null ? null : instantOf($to),
    ]);

    return $query === [] ? $url : $url . '?' . http_build_query($query);
}

function instantOf(string $value): string
{
    return Carbon::parse($value)->utc()->format('Y-m-d\TH:i:s.v\Z');
}

function timelineEntry(User $user, string $startedAt, int $seconds, ?Project $project = null, ?Task $task = null): TimeEntry
{
    $project ??= Project::factory()->create();
    $start = Carbon::parse($startedAt);

    return TimeEntry::factory()->forUser($user->id)->create([
        'project_id'       => $project->id,
        'task_id'          => $task?->id,
        'started_at'       => $start,
        'ended_at'         => $start->copy()->addSeconds($seconds),
        'captured_seconds' => $seconds,
        'tracked_seconds'  => $seconds,
    ]);
}

test('the caller gets their own entries for the window', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create(['name' => '[sparta] Claude Design']);
        $task    = Task::factory()->create(['project_id' => $project->id, 'title' => 'New hours section']);

        timelineEntry($member, '2026-09-22T10:54:00Z', 180, $project, $task);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertJsonCount(1, 'entries');
    $response->assertJsonPath('entries.0.started_at', '2026-09-22T10:54:00.000Z');
    $response->assertJsonPath('entries.0.ended_at', '2026-09-22T10:57:00.000Z');
    $response->assertJsonPath('entries.0.tracked_seconds', 180);
    $response->assertJsonPath('entries.0.project.name', '[sparta] Claude Design');
    $response->assertJsonPath('entries.0.task.title', 'New hours section');
});

test('another member entries in the same organization are excluded', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);
    $colleague    = activeMemberOf($organization);

    $organization->run(function () use ($member, $colleague): void {
        timelineEntry($member, '2026-09-22T10:00:00Z', 600);
        timelineEntry($colleague, '2026-09-22T11:00:00Z', 9000);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertJsonCount(1, 'entries');
    $response->assertJsonPath('entries.0.tracked_seconds', 600);
});

test('the window is half open, so the from bound is included and the to bound is not', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        timelineEntry($member, '2026-09-21T23:59:00Z', 60);
        timelineEntry($member, '2026-09-22T00:00:00Z', 60);
        timelineEntry($member, '2026-09-23T00:00:00Z', 60);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertJsonCount(1, 'entries');
    $response->assertJsonPath('entries.0.started_at', '2026-09-22T00:00:00.000Z');
});

test('entries come back oldest first', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        timelineEntry($member, '2026-09-22T15:00:00Z', 60);
        timelineEntry($member, '2026-09-22T07:54:00Z', 60);
        timelineEntry($member, '2026-09-22T11:30:00Z', 60);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertJsonPath('entries.0.started_at', '2026-09-22T07:54:00.000Z');
    $response->assertJsonPath('entries.1.started_at', '2026-09-22T11:30:00.000Z');
    $response->assertJsonPath('entries.2.started_at', '2026-09-22T15:00:00.000Z');
});

test('an open entry is serialized with a null end', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        TimeEntry::factory()->forUser($member->id)->open()->create([
            'project_id' => Project::factory()->create()->id,
            'started_at' => Carbon::parse('2026-09-22T12:40:00Z'),
        ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertJsonPath('entries.0.ended_at', null);
});

test('an entry without a task is serialized with a null task', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        timelineEntry($member, '2026-09-22T10:00:00Z', 300);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertJsonPath('entries.0.task', null);
    $response->assertJsonStructure(['entries' => [['id', 'started_at', 'ended_at', 'tracked_seconds', 'project' => ['id', 'name']]]]);
});

test('the credited seconds are returned rather than the wall clock span', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        TimeEntry::factory()
            ->forUser($member->id)
            ->lasting(3600)
            ->withDiscardedIdle(600)
            ->create([
                'project_id' => Project::factory()->create()->id,
                'started_at' => Carbon::parse('2026-09-22T09:00:00Z'),
                'ended_at'   => Carbon::parse('2026-09-22T10:00:00Z'),
            ]);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertJsonPath('entries.0.tracked_seconds', 3000);
    expect($response->json('entries.0'))->not->toHaveKey('captured_seconds');
});

test('a day with nothing tracked returns an empty list rather than a 404', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertExactJson(['entries' => []]);
});

test('a window that ends in the future is accepted', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $this->travelTo(Carbon::parse('2026-09-22T12:00:00Z'));

    $organization->run(function () use ($member): void {
        timelineEntry($member, '2026-09-22T09:00:00Z', 1800);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertJsonCount(1, 'entries');
});

test('at most 500 entries come back', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $organization->run(function () use ($member): void {
        $project = Project::factory()->create();
        $start   = Carbon::parse('2026-09-22T00:00:00Z');

        $rows = [];

        for ($index = 0; $index < 501; $index++) {
            $startedAt = $start->copy()->addSeconds($index * 100);

            $rows[] = [
                'organization_id'  => $project->organization_id,
                'project_id'       => $project->id,
                'task_id'          => null,
                'user_id'          => $member->id,
                'started_at'       => $startedAt->format('Y-m-d H:i:s.v'),
                'ended_at'         => $startedAt->copy()->addSeconds(60)->format('Y-m-d H:i:s.v'),
                'captured_seconds' => 60,
                'tracked_seconds'  => 60,
                'created_at'       => now(),
                'updated_at'       => now(),
            ];
        }

        TimeEntry::query()->insert($rows);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertJsonCount(500, 'entries');
    $response->assertJsonPath('entries.0.started_at', '2026-09-22T00:00:00.000Z');
});

test('entries recorded in another tenant are not returned', function (): void {
    $organization = Organization::factory()->create();
    $other        = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $other->run(function () use ($member): void {
        timelineEntry($member, '2026-09-22T10:00:00Z', 4200);
    });

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertOk();
    $response->assertExactJson(['entries' => []]);
});

test('a non-member is forbidden', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($outsider))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertStatus(403);
});

test('an unknown organization slug is refused', function (): void {
    $member = activeMemberOf(Organization::factory()->create());

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl('not-a-real-slug', '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertStatus(404);
});

test('an unauthenticated request is refused', function (): void {
    $organization = Organization::factory()->create();

    $response = $this->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'));

    $response->assertStatus(401);
});

test('from is required', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, null, '2026-09-23T00:00:00Z'));

    $response->assertStatus(422);
});

test('to is required', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z'));

    $response->assertStatus(422);
});

test('a timestamp that is not an ISO 8601 instant is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson("/api/organizations/{$organization->slug}/time-entries?" . http_build_query([
            'from' => '2026-09-22',
            'to'   => '2026-09-23',
        ]));

    $response->assertStatus(422);
});

test('a window that ends before it starts is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-09-23T00:00:00Z', '2026-09-22T00:00:00Z'));

    $response->assertStatus(422);
});

test('a window spanning more than 45 days is refused', function (): void {
    $organization = Organization::factory()->create();
    $member       = activeMemberOf($organization);

    $response = $this->withHeaders(tokenHeaderFor($member))
        ->getJson(timeEntriesUrl($organization, '2026-06-01T00:00:00Z', '2026-09-01T00:00:00Z'));

    $response->assertStatus(422);
});

test('a refused request never queries the tenant time entries table', function (): void {
    $organization = Organization::factory()->create();
    $outsider     = activeMemberOf(Organization::factory()->create());

    $queries = capturedQueries(function () use ($outsider, $organization): void {
        $this->withHeaders(tokenHeaderFor($outsider))
            ->getJson(timeEntriesUrl($organization, '2026-09-22T00:00:00Z', '2026-09-23T00:00:00Z'))
            ->assertStatus(403);
    });

    expect(queriesTouching($queries, 'time_entries'))->toBe(0);
});
