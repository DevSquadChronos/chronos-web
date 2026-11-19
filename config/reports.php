<?php

declare(strict_types = 1);

return [
    'estimates_export' => [
        'sync_limit' => (int) env('ESTIMATES_EXPORT_SYNC_LIMIT', 1000),
        'link_days'  => (int) env('ESTIMATES_EXPORT_LINK_DAYS', 7),
    ],
];
