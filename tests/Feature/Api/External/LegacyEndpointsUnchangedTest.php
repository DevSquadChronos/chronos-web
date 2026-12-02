<?php

declare(strict_types = 1);

use App\Models\OrganizationApiKey;
use App\Models\Project;
use App\Models\TimeEntry;
use App\Models\User;
use App\Support\DefaultOrganizationRoles;
use Carbon\CarbonImmutable;

test('the users endpoint keeps its legacy fields and adds active and deleted_at', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $this->withToken($key)->getJson(route('api.external.users.index'))
        ->assertOk()
        ->assertExactJson(['data' => [[
            'id'             => $owner->id,
            'name'           => $owner->name,
            'email'          => $owner->email,
            'timezone'       => $organization->run(fn() => $owner->resolvedTimezone()),
            'deactivated_at' => null,
            'active'         => true,
            'deleted_at'     => null,
        ]]]);
});

test('the legacy worklog keeps cursor paging and its 31 day window', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $developer = activeMemberOf($organization, DefaultOrganizationRoles::MEMBER);

    $organization->run(function () use ($developer): void {
        $project = Project::factory()->create();

        foreach (['2026-11-03 09:00:00', '2026-11-03 10:00:00', '2026-11-03 11:00:00'] as $startedAt) {
            $start = CarbonImmutable::parse($startedAt, 'UTC');

            TimeEntry::factory()->forProject($project)->forUser($developer->id)->create([
                'started_at'       => $start,
                'ended_at'         => $start->addHour(),
                'captured_seconds' => 3600,
                'tracked_seconds'  => 3600,
            ]);
        }
    });

    $window = ['from' => '2026-11-01T00:00:00Z', 'to' => '2026-11-08T00:00:00Z', 'per_page' => 2];

    $response = $this->withToken($key)->getJson(route('api.external.activity.worklog', $window))->assertOk();

    expect(array_keys($response->json()))->toBe(['data', 'links', 'meta'])
        ->and($response->json('data'))->toHaveCount(2)
        ->and($response->json('meta'))->toHaveKeys(['path', 'per_page', 'next_cursor', 'prev_cursor'])
        ->and($response->json('meta.per_page'))->toBe(2)
        ->and($response->json('meta.next_cursor'))->not->toBeNull();

    $this->withToken($key)->getJson(route('api.external.activity.worklog', ['from' => '2026-10-01T00:00:00Z', 'to' => '2026-11-01T00:00:00Z']))->assertOk();
    $this->withToken($key)->getJson(route('api.external.activity.worklog', ['from' => '2026-10-01T00:00:00Z', 'to' => '2026-11-02T00:00:00Z']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('to');
});

test('the legacy stats endpoint keeps its payload', function (): void {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;
    $key          = OrganizationApiKey::generateKey();

    $organization->run(fn() => OrganizationApiKey::factory()->withKey($key)->create(['connected_by_user_id' => $owner->id]));

    $this->withToken($key)->getJson(route('api.external.stats.total', [
        'from'    => '2026-11-01T00:00:00Z',
        'to'      => '2026-11-08T00:00:00Z',
        'user_id' => $owner->id,
    ]))->assertOk()->assertExactJson(['data' => ['user_id' => $owner->id, 'total_mins' => 0, 'idle_mins' => 0, 'idle_mins_ratio' => 0]]);
});
