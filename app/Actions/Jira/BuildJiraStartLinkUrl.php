<?php

declare(strict_types = 1);

namespace App\Actions\Jira;

use App\Models\Organization;

class BuildJiraStartLinkUrl
{
    private const string KEY_PLACEHOLDER = 'ISSUE-0';

    /**
     * The organization's start link with Jira's smart value for the work item key, ready to paste into an automation rule.
     */
    public function template(Organization $organization): string
    {
        return str_replace(
            self::KEY_PLACEHOLDER,
            '{{issue.key}}',
            route('jira.start-link', ['organization' => $organization->slug, 'key' => self::KEY_PLACEHOLDER]),
        );
    }
}
