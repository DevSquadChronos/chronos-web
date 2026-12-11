<?php

declare(strict_types = 1);

use App\Actions\Jira\RefreshJiraAccessToken;
use App\Actions\Jira\SyncJiraProjects;
use App\Enums\JiraSyncStatus;
use App\Models\JiraConnection;
use App\Models\Organization;
use App\Services\Jira\Exceptions\JiraConnectionFailed;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();

    config()->set('services.atlassian', [
        'client_id'     => 'client-id',
        'client_secret' => 'client-secret',
        'redirect'      => 'https://chronos.test/integrations/jira/callback',
    ]);
});

test('a token valid for more than a minute is used as it is', function (): void {
    Http::fake();

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->create(['access_token' => 'still-valid', 'token_expires_at' => now()->addMinutes(2)]);

        expect(app(RefreshJiraAccessToken::class)->handle($connection))->toBe('still-valid');
    });

    Http::assertNothingSent();
});

test('an expiring token is refreshed and the rotated tokens are saved', function (): void {
    Http::fake(['auth.atlassian.com/oauth/token' => Http::response([
        'access_token'  => 'fresh-access',
        'refresh_token' => 'rotated-refresh',
        'expires_in'    => 3600,
    ])]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->expiredToken()->create(['refresh_token' => 'old-refresh']);

        expect(app(RefreshJiraAccessToken::class)->handle($connection))->toBe('fresh-access');

        $connection->refresh();

        expect($connection->access_token)->toBe('fresh-access')
            ->and($connection->refresh_token)->toBe('rotated-refresh')
            ->and($connection->token_expires_at->isAfter(now()->addMinutes(59)))->toBeTrue();
    });

    Http::assertSent(fn(Request $request) => $request['grant_type'] === 'refresh_token'
        && $request['refresh_token'] === 'old-refresh'
        && $request['client_id'] === 'client-id'
        && $request['client_secret'] === 'client-secret');
});

test('a refused refresh means access was revoked', function (int $status, array $body): void {
    Http::fake(['auth.atlassian.com/oauth/token' => Http::response($body, $status)]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->expiredToken()->create();

        app(RefreshJiraAccessToken::class)->handle($connection);
    });
})->with([
    'invalid grant' => [403, ['error' => 'invalid_grant']],
    'unauthorized'  => [401, []],
])->throws(JiraConnectionFailed::class, 'Chronos lost access to Jira. Disconnect Jira and connect again.');

test('a sync with an expired token refreshes it first', function (): void {
    Http::fake([
        'auth.atlassian.com/oauth/token'                         => Http::response(['access_token' => 'fresh-access', 'refresh_token' => 'rotated', 'expires_in' => 3600]),
        'api.atlassian.com/ex/jira/*/rest/api/3/project/search*' => Http::response(['values' => [], 'isLast' => true]),
        'api.atlassian.com/ex/jira/*/rest/api/3/field'           => Http::response([]),
    ]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->expiredToken()->syncing()->create();

        app(SyncJiraProjects::class)->handle($connection);

        expect($connection->refresh()->sync_status)->toBe(JiraSyncStatus::Completed);
    });

    Http::assertSent(fn(Request $request) => str_contains($request->url(), 'project/search')
        && $request->header('Authorization') === ['Bearer fresh-access']);
});

test('a sync whose refresh is refused records lost access', function (): void {
    Http::fake(['auth.atlassian.com/oauth/token' => Http::response(['error' => 'invalid_grant'], 403)]);

    $organization = Organization::factory()->create();

    $organization->run(function (): void {
        $connection = JiraConnection::factory()->expiredToken()->syncing()->create();

        app(SyncJiraProjects::class)->handle($connection);

        $connection->refresh();

        expect($connection->sync_status)->toBe(JiraSyncStatus::Failed)
            ->and($connection->last_sync_error)->toBe('Chronos lost access to Jira. Disconnect Jira and connect again.');
    });
});
