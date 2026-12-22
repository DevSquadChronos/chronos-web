<?php

declare(strict_types = 1);

use App\Services\Jira\Exceptions\JiraConnectionFailed;
use App\Services\Jira\JiraService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::preventStrayRequests();
});

const JIRA_SPRINT_FIELD_IDS = ['storyPoints' => [], 'sprints' => ['customfield_10020']];

test('a token response missing any part is refused', function (array $response): void {
    Http::fake(['auth.atlassian.com/oauth/token' => Http::response($response)]);

    expect(fn() => app(JiraService::class)->exchangeCode('the-code'))
        ->toThrow(JiraConnectionFailed::class, 'Jira was not connected. Please try again.');
})->with([
    'no access token'  => [['refresh_token' => 'refresh', 'expires_in' => 3600]],
    'no refresh token' => [['access_token' => 'access', 'expires_in' => 3600]],
    'no expiry'        => [['access_token' => 'access', 'refresh_token' => 'refresh']],
]);

test('a jira field without an id is ignored', function (): void {
    Http::fake(['api.atlassian.com/ex/jira/cloud/rest/api/3/field' => Http::response([
        ['name' => 'Sprint'],
        ['id' => 'customfield_10020', 'name' => 'Sprint'],
    ])]);

    expect(app(JiraService::class)->fetchFieldIds('cloud', 'token'))->toBe(JIRA_SPRINT_FIELD_IDS);
});

test('an issue completed at an unreadable date has no completion date', function (): void {
    Http::fake(['api.atlassian.com/ex/jira/cloud/rest/api/3/search/jql*' => Http::response(['issues' => [[
        'id'     => '20001',
        'key'    => 'WEB-1',
        'fields' => [
            'summary'                  => 'Login screen',
            'project'                  => ['id' => '10001'],
            'status'                   => ['statusCategory' => ['key' => 'done']],
            'statuscategorychangedate' => 'not a date',
        ],
    ]], 'isLast' => true])]);

    $issues = app(JiraService::class)->fetchIssues('cloud', 'token', '10001', JIRA_SPRINT_FIELD_IDS, now());

    expect($issues)->toHaveCount(1)
        ->and($issues[0]->key)->toBe('WEB-1')
        ->and($issues[0]->completedAt)->toBeNull();
});

test('the done issues are read from every page', function (): void {
    Http::fake(['api.atlassian.com/ex/jira/cloud/rest/api/3/search/jql*' => fn(Request $request) => Http::response(
        data_get($request->data(), 'nextPageToken') === 'page-2'
            ? ['issues' => [['id' => '20002']], 'isLast' => true]
            : ['issues' => [['id' => '20001']], 'nextPageToken' => 'page-2', 'isLast' => false],
    )]);

    expect(app(JiraService::class)->fetchDoneIssueIds('cloud', 'token', ['20001', '20002', '20003']))->toBe(['20001', '20002']);

    Http::assertSentCount(2);
});

test('a sprint id that is not a number never reaches the jira query', function (): void {
    expect(fn() => app(JiraService::class)->fetchSprint('cloud', 'token', '7 OR project = 1', JIRA_SPRINT_FIELD_IDS))
        ->toThrow(InvalidArgumentException::class);

    Http::assertNothingSent();
});

test('a site without a sprint field has no sprint to look up', function (): void {
    expect(app(JiraService::class)->fetchSprint('cloud', 'token', '7', ['storyPoints' => [], 'sprints' => []]))->toBeNull();

    Http::assertNothingSent();
});

test('a sprint none of its issues still lists is not found', function (): void {
    Http::fake(['api.atlassian.com/ex/jira/cloud/rest/api/3/search/jql*' => Http::response(['issues' => [
        ['id' => '20001', 'key' => 'WEB-1', 'fields' => ['customfield_10020' => [['id' => 8, 'name' => 'Sprint 8', 'state' => 'active']]]],
    ], 'isLast' => true])]);

    expect(app(JiraService::class)->fetchSprint('cloud', 'token', '7', JIRA_SPRINT_FIELD_IDS))->toBeNull();
});
