<?php

declare(strict_types = 1);

use App\Enums\TimeEntrySource;
use App\Models\OrganizationApiKey;
use App\Models\Project;
use App\Models\Task;
use App\Models\TimeEntry;
use App\Models\TimeEntryAdjustment;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

const WINDOW = ['from' => '2026-11-02T00:00:00.000Z', 'to' => '2026-11-09T00:00:00.000Z'];

function entriesFor(string $key, array $query = []): Illuminate\Testing\TestResponse
{
    return test()->withToken($key)->getJson(route('api.external.time-entries.index', [...WINDOW, ...$query]));
}

test('the window is required and bounded', function (array $query, string $field) {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $this->withToken($key)->getJson(route('api.external.time-entries.index', $query))->assertUnprocessable()->assertJsonValidationErrors($field);
})->with([
    'no from'        => [['to' => '2026-11-09T00:00:00Z'], 'from'],
    'no to'          => [['from' => '2026-11-02T00:00:00Z'], 'to'],
    'to equals from' => [['from' => '2026-11-02T00:00:00Z', 'to' => '2026-11-02T00:00:00Z'], 'to'],
    'to before from' => [['from' => '2026-11-09T00:00:00Z', 'to' => '2026-11-02T00:00:00Z'], 'to'],
    'beyond 45 days' => [['from' => '2026-10-01T00:00:00Z', 'to' => '2026-11-16T00:00:00Z'], 'to'],
    'not an instant' => [['from' => 'last week', 'to' => '2026-11-09T00:00:00Z'], 'from'],
]);

test('exactly 45 days is accepted', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $this->withToken($key)->getJson(route('api.external.time-entries.index', ['from' => '2026-10-01T00:00:00Z', 'to' => '2026-11-15T00:00:00Z']))->assertOk();
});

test('every user is returned without user_id, in started_at then id order across pages', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $other     = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $ids = $organization->run(function () use ($developer, $other) {
        $project = Project::factory()->create();

        $ids = [];

        foreach ([[$developer, '2026-11-03 10:00:00'], [$other, '2026-11-03 09:00:00'], [$developer, '2026-11-03 10:00:00'], [$other, '2026-11-04 08:00:00']] as [$user, $startedAt]) {
            $start = CarbonImmutable::parse($startedAt, 'UTC');

            $ids[] = TimeEntry::factory()->forProject($project)->forUser($user->id)->create([
                'started_at'       => $start,
                'ended_at'         => $start->addHour(),
                'captured_seconds' => 3600,
                'tracked_seconds'  => 3600,
            ])->id;
        }

        return $ids;
    });

    $expected = [$ids[1], $ids[0], $ids[2], $ids[3]];

    $one = entriesFor($key, ['limit' => 2, 'page' => 1])->assertJsonPath('meta.current_page', 1)->assertJsonPath('meta.per_page', 2)->assertJsonPath('meta.total', 4);
    $two = entriesFor($key, ['limit' => 2, 'page' => 2]);

    expect([...$one->json('data.*.id'), ...$two->json('data.*.id')])->toBe($expected)
        ->and(entriesFor($key)->json('data.*.id'))->toBe($expected);
});

test('an entry is shaped as the contract says', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $developer->forceFill(['email' => 'Emily@Acme.com'])->save();

    $entry = $organization->run(function () use ($developer) {
        $project = Project::factory()->create(['name' => 'Chronos Redesign']);
        $task    = Task::factory()->create(['project_id' => $project->id, 'title' => 'Fix login']);

        $entry = TimeEntry::factory()->forProject($project)->forUser($developer->id)->create([
            'started_at'           => '2026-11-04 13:00:00',
            'ended_at'             => '2026-11-04 14:00:00',
            'task_id'              => $task->id,
            'captured_seconds'     => 3700,
            'tracked_seconds'      => 3600,
            'manually_adjusted_at' => '2026-11-04 14:05:00',
        ]);

        TimeEntryAdjustment::factory()->forUser($developer->id)->create(['time_entry_id' => $entry->id, 'reason' => 'Older reason']);
        TimeEntryAdjustment::factory()->forUser($developer->id)->create(['time_entry_id' => $entry->id, 'reason' => 'Adjusted: forgot to stop']);
        TimeEntry::query()->whereKey($entry->id)->update(['updated_at' => '2026-11-04 14:05:00.123']);

        return $entry;
    });

    $response = entriesFor($key)->assertOk();

    $response->assertJsonPath('data.0', [
        'id'                   => $entry->id,
        'user'                 => ['id' => $developer->id, 'email' => 'emily@acme.com'],
        'project'              => ['id' => $entry->project_id, 'name' => 'Chronos Redesign'],
        'task'                 => ['id' => $entry->task_id, 'name' => 'Fix login', 'jira_key' => null],
        'started_at'           => '2026-11-04T13:00:00.000Z',
        'ended_at'             => '2026-11-04T14:00:00.000Z',
        'tracked_seconds'      => 3600,
        'captured_seconds'     => 3700,
        'mode'                 => 'tracked',
        'note'                 => 'Adjusted: forgot to stop',
        'manually_adjusted_at' => '2026-11-04T14:05:00.000Z',
        'updated_at'           => '2026-11-04T14:05:00.123Z',
    ]);

    expect(array_keys($response->json('data.0')))->not->toContain('deleted_at');
});

test('PTO has no project or task and a running entry has no end', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () use ($developer) {
        TimeEntry::factory()->forProject(Project::factory()->create())->forUser($developer->id)->create([
            'started_at'       => '2026-11-03 00:00:00',
            'ended_at'         => '2026-11-03 08:00:00',
            'captured_seconds' => 28800,
            'tracked_seconds'  => 28800,
            'source'           => TimeEntrySource::Pto,
            'project_id'       => null,
        ]);

        TimeEntry::factory()->forProject(Project::factory()->create())->forUser($developer->id)->create([
            'started_at'       => '2026-11-04 09:00:00',
            'ended_at'         => null,
            'captured_seconds' => 0,
            'tracked_seconds'  => 0,
        ]);
    });

    $data = entriesFor($key)->json('data');

    expect($data[0]['mode'])->toBe('pto')->and($data[0]['project'])->toBeNull()->and($data[0]['task'])->toBeNull()
        ->and($data[1]['ended_at'])->toBeNull();
});

test('the window filters on started_at by default and on updated_at on request', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $edited = $organization->run(function () use ($developer) {
        $project = Project::factory()->create();
        $edited  = TimeEntry::factory()->forProject($project)->forUser($developer->id)->create([
            'started_at'       => '2026-10-20 09:00:00',
            'ended_at'         => '2026-10-20 10:00:00',
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);

        TimeEntry::factory()->forProject($project)->forUser($developer->id)->create([
            'started_at'       => '2026-11-03 09:00:00',
            'ended_at'         => '2026-11-03 10:00:00',
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);

        TimeEntry::query()->whereKey($edited->id)->update(['updated_at' => '2026-11-05 12:00:00.000']);
        TimeEntry::query()->where('id', '<>', $edited->id)->update(['updated_at' => '2026-10-21 12:00:00.000']);

        return $edited;
    });

    expect(entriesFor($key)->json('meta.total'))->toBe(1)
        ->and(entriesFor($key)->json('data.0.id'))->not->toBe($edited->id)
        ->and(entriesFor($key, ['time_basis' => 'updated_at'])->json('data.*.id'))->toBe([$edited->id]);

    entriesFor($key, ['time_basis' => 'created_at'])->assertUnprocessable()->assertJsonValidationErrors('time_basis');
});

test('deleted entries only appear when asked for, with their deletion time', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $deleted = $organization->run(function () use ($developer) {
        $project = Project::factory()->create();

        TimeEntry::factory()->forProject($project)->forUser($developer->id)->create([
            'started_at'       => '2026-11-03 09:00:00',
            'ended_at'         => '2026-11-03 10:00:00',
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);

        $deleted = TimeEntry::factory()->forProject($project)->forUser($developer->id)->create([
            'started_at'       => '2026-11-03 10:00:00',
            'ended_at'         => '2026-11-03 11:00:00',
            'captured_seconds' => 3600,
            'tracked_seconds'  => 3600,
        ]);

        $deleted->delete();

        return $deleted;
    });

    expect(entriesFor($key)->json('meta.total'))->toBe(1);

    $response = entriesFor($key, ['include_deleted' => 'true']);

    expect($response->json('meta.total'))->toBe(2)
        ->and($response->json('data.0'))->toHaveKey('deleted_at', null)
        ->and($response->json('data.1.id'))->toBe($deleted->id)
        ->and($response->json('data.1.deleted_at'))->not->toBeNull();
});

test('a user and a project filter narrow the list and are validated against the organization', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    $one = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $two = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    [$projectA, $projectB] = $organization->run(function () use ($one, $two) {
        $a = Project::factory()->create();
        $b = Project::factory()->create();

        foreach ([[$a, $one], [$b, $two]] as [$project, $user]) {
            TimeEntry::factory()->forProject($project)->forUser($user->id)->create([
                'started_at'       => '2026-11-03 09:00:00',
                'ended_at'         => '2026-11-03 10:00:00',
                'captured_seconds' => 3600,
                'tracked_seconds'  => 3600,
            ]);
        }

        return [$a, $b];
    });

    $foreignProject = $other->run(fn() => Project::factory()->create());

    expect(entriesFor($key, ['user_id' => $one->id])->json('meta.total'))->toBe(1)
        ->and(entriesFor($key, ['project_id' => $projectB->id])->json('data.0.user.id'))->toBe($two->id)
        ->and($projectA->id)->not->toBe($projectB->id);

    entriesFor($key, ['user_id' => $otherOwner->id])->assertUnprocessable()->assertJsonValidationErrors('user_id');
    entriesFor($key, ['project_id' => $foreignProject->id])->assertUnprocessable()->assertJsonValidationErrors('project_id');
});

test('another organization entries never appear', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $otherOwner = User::factory()->withOrganization()->create();
    $other      = $otherOwner->currentOrganization;

    $other->run(fn() => TimeEntry::factory()->forProject(Project::factory()->create())->forUser(activeMemberOf($other)->id)->create([
        'started_at'       => '2026-11-03 09:00:00',
        'ended_at'         => '2026-11-03 10:00:00',
        'captured_seconds' => 3600,
        'tracked_seconds'  => 3600,
    ]));

    entriesFor($key)->assertJsonPath('meta.total', 0);
});

test('a ten thousand entry week pages fast and uses the organization indexes', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);
    $project   = $organization->run(fn() => Project::factory()->create());

    $rows = [];

    foreach (range(0, 9999) as $i) {
        $start  = CarbonImmutable::parse('2026-11-02 00:00:00', 'UTC')->addSeconds($i * 60);
        $rows[] = [
            'organization_id'  => $organization->id,
            'project_id'       => $project->id,
            'source'           => 'tracked',
            'user_id'          => $developer->id,
            'started_at'       => $start->format('Y-m-d H:i:s.v'),
            'ended_at'         => $start->addSeconds(50)->format('Y-m-d H:i:s.v'),
            'captured_seconds' => 50,
            'tracked_seconds'  => 50,
            'created_at'       => $start->format('Y-m-d H:i:s.v'),
            'updated_at'       => $start->format('Y-m-d H:i:s.v'),
        ];
    }

    foreach (array_chunk($rows, 1000) as $chunk) {
        DB::table('time_entries')->insert($chunk);
    }

    $queries = 0;
    DB::listen(function () use (&$queries) {
        $queries++;
    });

    $startedAt = microtime(true);
    $response  = entriesFor($key, ['from' => '2026-11-02T00:00:00Z', 'to' => '2026-11-09T00:00:00Z', 'limit' => 200, 'page' => 20])->assertOk();
    $elapsed   = microtime(true) - $startedAt;

    expect($response->json('meta.total'))->toBe(10000)
        ->and($response->json('data'))->toHaveCount(200)
        ->and($elapsed)->toBeLessThan(2.0)
        ->and($queries)->toBeLessThan(15);

    DB::statement('analyze table time_entries');

    foreach (['started_at', 'updated_at'] as $column) {
        $plan = DB::select(
            "explain select * from time_entries where organization_id = ? and {$column} >= ? and {$column} < ? and deleted_at is null",
            [$organization->id, '2026-11-02 00:00:00', '2026-11-02 06:00:00'],
        );

        $text = collect($plan)->map(fn($row) => implode(' ', (array) $row))->implode(' ');

        expect($text)->not->toContain('Table scan')->toContain('time_entries_organization_id_');
    }
});
