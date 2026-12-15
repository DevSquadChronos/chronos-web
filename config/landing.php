<?php

declare(strict_types = 1);

return [
    /*
    | Public source repository linked from the landing page. The GitHub buttons are hidden when it is empty.
    */
    'repository_url' => env('CHRONOS_REPOSITORY_URL'),

    /*
    | Download link for the macOS desktop app. The download button is hidden when it is empty.
    */
    'desktop_download_url' => env('CHRONOS_DESKTOP_DOWNLOAD_URL'),
];
