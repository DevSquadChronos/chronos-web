<?php

declare(strict_types = 1);

use App\Actions\Jira\ResolveStoryPointsField;
use App\Models\JiraConnection;
use App\Models\User;
use Illuminate\Support\Facades\Http;

test('it detects and caches the story point estimate field', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create([
            'connected_by_user_id'  => $owner->id,
            'story_points_field_id' => null,
        ]);

        Http::fake(['*/rest/api/3/field' => Http::response([
            ['id' => 'customfield_10001', 'name' => 'Sprint'],
            ['id' => 'customfield_10016', 'name' => 'Story point estimate'],
        ])]);

        $field = app(ResolveStoryPointsField::class)->handle($connection);

        expect($field)->toBe('customfield_10016')
            ->and($connection->fresh()->story_points_field_id)->toBe('customfield_10016');
    });
});

test('it returns the cached field without calling Jira again', function () {
    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create([
            'connected_by_user_id'  => $owner->id,
            'story_points_field_id' => 'customfield_42',
        ]);

        Http::fake();

        expect(app(ResolveStoryPointsField::class)->handle($connection))->toBe('customfield_42');

        Http::assertNothingSent();
    });
});

test('it falls back to the configured default when no field matches, without caching it', function () {
    config(['jira.story_points_field' => 'customfield_default']);

    $owner        = User::factory()->withOrganization()->create();
    $organization = $owner->currentOrganization;

    $organization->run(function () use ($owner) {
        $connection = JiraConnection::factory()->create([
            'connected_by_user_id'  => $owner->id,
            'story_points_field_id' => null,
        ]);

        Http::fake(['*/rest/api/3/field' => Http::response([
            ['id' => 'customfield_10001', 'name' => 'Flagged'],
        ])]);

        expect(app(ResolveStoryPointsField::class)->handle($connection))->toBe('customfield_default')
            ->and($connection->fresh()->story_points_field_id)->toBeNull();
    });
});
