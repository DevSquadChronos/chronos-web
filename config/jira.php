<?php

declare(strict_types = 1);

return [
    /*
     * The Jira field that holds the team's story-point estimate. Team-managed
     * projects expose it as "Story point estimate" (customfield_10016) by
     * default; company-managed projects may use a different custom field id.
     */
    'story_points_field' => env('JIRA_STORY_POINTS_FIELD', 'customfield_10016'),

    /*
     * Hours represented by a single story point. When an issue has no time-based
     * original estimate, the sprint sync converts its story points into
     * estimate_seconds at this rate (default: 1 point = 2 hours).
     */
    'hours_per_point' => (float) env('JIRA_HOURS_PER_POINT', 2),
];
