<?php

declare(strict_types = 1);

namespace App\Services\Jira\Exceptions;

use Exception;

class JiraSprintImportFailed extends Exception
{
    private function __construct(string $message)
    {
        parent::__construct($message);
    }

    public static function noActiveSprint(): self
    {
        return new self('No active sprint was found on the selected board.');
    }

    public static function invalidCredentials(): self
    {
        return new self('Jira rejected the stored credentials. Reconnect your Jira account and try again.');
    }

    public static function apiUnavailable(): self
    {
        return new self('Jira could not be reached while importing the sprint. Try again later.');
    }
}
