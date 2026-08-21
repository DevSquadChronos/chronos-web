<?php

declare(strict_types = 1);

use App\Support\JiraApi;

test('boardsUrl works with a bare host or a full site URL', function (string $site) {
    expect(JiraApi::boardsUrl($site, 'CHR'))
        ->toBe('https://acme.atlassian.net/rest/agile/1.0/board?projectKeyOrId=CHR');
})->with([
    'bare host' => ['acme.atlassian.net'],
    'full url'  => ['https://acme.atlassian.net'],
]);

test('activeSprintsUrl builds the board sprint endpoint', function () {
    expect(JiraApi::activeSprintsUrl('https://acme.atlassian.net', '1785'))
        ->toBe('https://acme.atlassian.net/rest/agile/1.0/board/1785/sprint?state=active');
});

test('sprintIssuesUrl paginates with startAt and requests only the fields we use', function () {
    expect(JiraApi::sprintIssuesUrl('https://acme.atlassian.net', '16815', 50))
        ->toBe('https://acme.atlassian.net/rest/agile/1.0/sprint/16815/issue?startAt=50&maxResults=50&fields=summary,description,assignee');
});
