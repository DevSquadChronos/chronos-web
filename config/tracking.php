<?php

declare(strict_types = 1);

return [
    'max_pending_per_session'  => (int) env('TRACKING_MAX_PENDING_PER_SESSION', 200),
    'processed_retention_days' => 7,
    'failed_retention_days'    => 30,
];
