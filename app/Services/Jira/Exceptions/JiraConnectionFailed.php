<?php

declare(strict_types = 1);

namespace App\Services\Jira\Exceptions;

use Exception;

class JiraConnectionFailed extends Exception
{
    public static function authorizationFailed(): self
    {
        return new self(__('Jira was not connected. Please try again.'));
    }

    public static function siteNotAccessible(string $site): self
    {
        return new self(__("The Atlassian account you signed in with can't open :site.", ['site' => $site]));
    }

    public static function alreadyConnected(): self
    {
        return new self(__('Jira is already connected.'));
    }

    public static function accessRevoked(): self
    {
        return new self(__('Chronos lost access to Jira. Disconnect Jira and connect again.'));
    }

    public static function unreachable(): self
    {
        return new self(__("We couldn't reach Jira. Try syncing again in a few minutes."));
    }
}
