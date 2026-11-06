<?php

declare(strict_types = 1);

return [
    /*
     * Hours represented by a single story point. The task sync converts an
     * issue's story points into estimate_seconds at the linked project's rate,
     * falling back to this default when the project has no rate of its own.
     */
    'hours_per_point' => (float) env('JIRA_HOURS_PER_POINT', 2),
];
