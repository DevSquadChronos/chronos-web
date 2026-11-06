<?php

declare(strict_types = 1);

use App\Actions\Jira\FetchSprintIssues;
use App\Models\JiraConnection;
use App\Services\Jira\Data\JiraIssue;
use App\Services\Jira\Exceptions\JiraSprintImportFailed;
use Illuminate\Support\Facades\Http;

test('it maps issue fields including an ADF description into plain fields', function () {
    Http::fake([
        '*/rest/agile/1.0/sprint/*/issue*' => Http::response([
            'isLast' => true,
            'issues' => [
                [
                    'id'     => '10050',
                    'key'    => 'HSP-42',
                    'fields' => [
                        'summary'     => 'Fix the login bug',
                        'description' => [
                            'type'    => 'doc',
                            'content' => [
                                [
                                    'type'    => 'paragraph',
                                    'content' => [
                                        ['type' => 'text', 'text' => 'Users cannot log in.'],
                                    ],
                                ],
                            ],
                        ],
                        'assignee'             => ['emailAddress' => 'ada@acme.com'],
                        'reporter'             => ['emailAddress' => 'grace@acme.com'],
                        'timeoriginalestimate' => 7200,
                    ],
                ],
            ],
        ]),
    ]);

    $connection = JiraConnection::factory()->make(['site_url' => 'https://acme.atlassian.net']);

    $issues = app(FetchSprintIssues::class)->handle($connection, 16815);

    expect($issues)->toEqual([
        new JiraIssue(
            id: '10050',
            key: 'HSP-42',
            title: 'Fix the login bug',
            description: 'Users cannot log in.',
            assigneeEmail: 'ada@acme.com',
            reporterEmail: 'grace@acme.com',
            estimateSeconds: 7200,
        ),
    ]);

    Http::assertSent(fn($request): bool => str_contains((string) $request->url(), 'timeoriginalestimate'));
});

test('it maps a missing original estimate as null', function () {
    Http::fake([
        '*/rest/agile/1.0/sprint/*/issue*' => Http::response([
            'isLast' => true,
            'issues' => [
                ['id' => '10060', 'key' => 'HSP-60', 'fields' => ['summary' => 'No estimate']],
            ],
        ]),
    ]);

    $connection = JiraConnection::factory()->make();

    $issues = app(FetchSprintIssues::class)->handle($connection, 16815);

    expect($issues[0]->estimateSeconds)->toBeNull();
});

test('it maps a plain-string description as-is', function () {
    Http::fake([
        '*/rest/agile/1.0/sprint/*/issue*' => Http::response([
            'isLast' => true,
            'issues' => [
                [
                    'id'     => '10051',
                    'key'    => 'HSP-43',
                    'fields' => [
                        'summary'     => 'Fix the signup bug',
                        'description' => "Users cannot sign up.\n\nSteps to reproduce: ...",
                    ],
                ],
            ],
        ]),
    ]);

    $connection = JiraConnection::factory()->make(['site_url' => 'https://acme.atlassian.net']);

    $issues = app(FetchSprintIssues::class)->handle($connection, 16815);

    expect($issues[0]->description)->toBe("Users cannot sign up.\n\nSteps to reproduce: ...");
});

test('it paginates through multiple pages of issues', function () {
    Http::fakeSequence('*/rest/agile/1.0/sprint/*/issue*')
        ->push([
            'isLast' => false,
            'issues' => [['id' => '1', 'key' => 'HSP-1', 'fields' => ['summary' => 'First']]],
        ])
        ->push([
            'isLast' => true,
            'issues' => [['id' => '2', 'key' => 'HSP-2', 'fields' => ['summary' => 'Second']]],
        ]);

    $connection = JiraConnection::factory()->make();

    $issues = app(FetchSprintIssues::class)->handle($connection, 16815);

    expect($issues)->toHaveCount(2)
        ->and(array_map(fn(JiraIssue $issue): string => $issue->id, $issues))->toBe(['1', '2']);
});

test('it throws apiUnavailable when the request fails', function () {
    Http::fake(['*/rest/agile/1.0/sprint/*/issue*' => Http::response([], 500)]);

    $connection = JiraConnection::factory()->make();

    expect(fn() => app(FetchSprintIssues::class)->handle($connection, 16815))
        ->toThrow(JiraSprintImportFailed::class);
});

test('it throws invalidCredentials when Jira rejects the stored token', function () {
    Http::fake(['*/rest/agile/1.0/sprint/*/issue*' => Http::response([], 401)]);

    $connection = JiraConnection::factory()->make();

    expect(fn() => app(FetchSprintIssues::class)->handle($connection, 16815))
        ->toThrow(JiraSprintImportFailed::class, 'Jira rejected the stored credentials. Reconnect your Jira account and try again.');
});

test('it throws invalidCredentials when Jira returns forbidden', function () {
    Http::fake(['*/rest/agile/1.0/sprint/*/issue*' => Http::response([], 403)]);

    $connection = JiraConnection::factory()->make();

    expect(fn() => app(FetchSprintIssues::class)->handle($connection, 16815))
        ->toThrow(JiraSprintImportFailed::class, 'Jira rejected the stored credentials. Reconnect your Jira account and try again.');
});
