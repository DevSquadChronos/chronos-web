<?php

declare(strict_types = 1);

namespace App\Support\Monitoring;

use App\Enums\IdleReminder;
use App\Enums\ScreenshotInterval;

readonly class ResolvedMonitoringSettings
{
    public function __construct(
        public bool $screenshotCapture,
        public bool $blurScreenshots,
        public ScreenshotInterval $screenshotInterval,
        public IdleReminder $idleReminder,
        public bool $membersCanDeleteScreenshots,
    ) {}

    public static function defaults(): self
    {
        return new self(
            screenshotCapture: true,
            blurScreenshots: false,
            screenshotInterval: ScreenshotInterval::TenMinutes,
            idleReminder: IdleReminder::FiveMinutes,
            membersCanDeleteScreenshots: false,
        );
    }
}
