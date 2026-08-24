<?php

declare(strict_types = 1);

use App\Services\Jira\Exceptions\JiraSprintImportFailed;

test('noActiveSprint carries a user-facing message', function () {
    expect(JiraSprintImportFailed::noActiveSprint()->getMessage())
        ->toBe('No active sprint was found on the selected board.');
});

test('apiUnavailable carries a user-facing message', function () {
    expect(JiraSprintImportFailed::apiUnavailable()->getMessage())
        ->toBe('Jira could not be reached while importing the sprint. Try again later.');
});

test('invalidCredentials carries a user-facing message', function () {
    expect(JiraSprintImportFailed::invalidCredentials()->getMessage())
        ->toBe('Jira rejected the stored credentials. Reconnect your Jira account and try again.');
});
