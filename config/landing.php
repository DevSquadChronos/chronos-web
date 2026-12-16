<?php

declare(strict_types = 1);

return [
    /*
    | Public source repository linked from the landing page. The GitHub buttons are hidden when it is empty.
    | The macOS download button uses services.chronos_app.download_url (DTT_APP_DOWNLOAD_URL).
    */
    'repository_url' => env('DTT_REPOSITORY_URL'),
];
