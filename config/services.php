<?php

declare(strict_types = 1);

$desktopScheme = env('CHRONOS_APP_SCHEME', 'chronos-app');

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key'    => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'google' => [
        'client_id'         => env('GOOGLE_CLIENT_ID'),
        'client_secret'     => env('GOOGLE_CLIENT_SECRET'),
        'redirect'          => env('GOOGLE_REDIRECT_URI'),
        'calendar_redirect' => env('GOOGLE_CALENDAR_REDIRECT_URI'),
    ],

    'atlassian' => [
        'client_id'     => env('ATLASSIAN_CLIENT_ID'),
        'client_secret' => env('ATLASSIAN_CLIENT_SECRET'),
        'redirect'      => env('ATLASSIAN_REDIRECT_URI'),
    ],

    'chronos_app' => [
        'scheme'          => $desktopScheme,
        'callback_uri'    => env('CHRONOS_APP_CALLBACK_URI', $desktopScheme . '://auth/callback'),
        'launch_uri'      => env('CHRONOS_APP_LAUNCH_URI', $desktopScheme . '://open'),
        'start_uri'       => env('CHRONOS_APP_START_URI', $desktopScheme . '://start-task'),
        'download_url'    => env('CHRONOS_APP_DOWNLOAD_URL'),
        'minimum_version' => env('CHRONOS_APP_MINIMUM_VERSION'),
        'rate_limits'     => [
            'read' => (int) (env('CHRONOS_APP_READ_RATE_LIMIT') ?: 120),
            'sync' => (int) (env('CHRONOS_APP_SYNC_RATE_LIMIT') ?: 300),
        ],
        'desktop_token_rate_limit' => (int) (env('CHRONOS_APP_DESKTOP_TOKEN_RATE_LIMIT') ?: 10),
    ],

    'api' => [
        'rate_limit' => (int) (env('API_RATE_LIMIT') ?: 60),
    ],

    'external_api' => [
        'rate_limit' => (int) (env('EXTERNAL_API_RATE_LIMIT') ?: 600),
    ],

    'time_doctor' => [
        'base_url' => env('TIME_DOCTOR_BASE_URL', 'https://api2.timedoctor.com'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel'              => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
