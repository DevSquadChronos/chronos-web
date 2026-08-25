<?php

declare(strict_types = 1);

namespace App\Support\Monitoring;

use App\Enums\MonitoringLayer;

readonly class MonitoringSources
{
    public function __construct(
        public MonitoringLayer $screenshotCapture,
        public MonitoringLayer $blurScreenshots,
        public MonitoringLayer $screenshotInterval,
        public MonitoringLayer $idleReminder,
    ) {}
}
