<?php

declare(strict_types = 1);

return [

    /*
    |--------------------------------------------------------------------------
    | Jira Cloud REST API
    |--------------------------------------------------------------------------
    |
    | Each organization stores its own Jira site host, so only the scheme and
    | the API path are shared across sites. They are configurable so a test or
    | staging environment can point at a local Jira stand-in.
    |
    */

    'scheme' => env('JIRA_SCHEME', 'https'),

    'api_path' => env('JIRA_API_PATH', '/rest/api/3'),

    'timeout' => (int) env('JIRA_TIMEOUT', 10),

    'connect_timeout' => (int) env('JIRA_CONNECT_TIMEOUT', 5),

    'retry_times' => (int) env('JIRA_RETRY_TIMES', 3),

    'retry_sleep_milliseconds' => (int) env('JIRA_RETRY_SLEEP', 100),

];
