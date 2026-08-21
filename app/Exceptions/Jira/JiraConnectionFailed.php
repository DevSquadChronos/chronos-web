<?php

declare(strict_types = 1);

namespace App\Exceptions\Jira;

use Exception;

/**
 * Carries a message that is safe (and useful) to show the user after a failed
 * Jira connection attempt. `$field` names the form input the message belongs
 * to, so it can be rendered inline instead of as a page-level error.
 */
class JiraConnectionFailed extends Exception
{
    private function __construct(string $message, public readonly string $field)
    {
        parent::__construct($message);
    }

    public static function invalidCredentials(): self
    {
        return new self(
            'Jira rejected those credentials. Check the email and API token, then try again.',
            'api_token',
        );
    }

    public static function siteUnreachable(string $site): self
    {
        return new self("We couldn't reach {$site}. Check the Jira site address and try again.", 'site');
    }

    public static function projectKeyNotFound(string $key): self
    {
        return new self("No Jira project with the key {$key} is visible to this account.", 'project_key');
    }

    public static function projectAlreadyLinked(): self
    {
        return new self('That Jira project is already connected to another project.', 'project_key');
    }
}
