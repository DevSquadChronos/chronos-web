<?php

declare(strict_types = 1);

return [
    /*
    | Serve the public landing page at /welcome and list it in the sitemap. Off by default, so a self-hosted
    | install does not advertise a marketing page to search engines; DevSquad's own deployment turns it on.
    */
    'enabled' => (bool) env('CHRONOS_LANDING_PAGE_ENABLED', false),

    /*
    | Public source repository linked from the landing page. The GitHub buttons are hidden when it is empty.
    | The macOS download button uses services.chronos_app.download_url (CHRONOS_APP_DOWNLOAD_URL).
    */
    'repository_url' => env('CHRONOS_REPOSITORY_URL'),
];
