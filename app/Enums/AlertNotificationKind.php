<?php

declare(strict_types = 1);

namespace App\Enums;

enum AlertNotificationKind: string
{
    case HoursOnTask  = 'hours_on_task';
    case TaskEstimate = 'task_estimate';
    case IdleTime     = 'idle_time';

    public static function fromAlertType(AlertType $type): self
    {
        return match ($type) {
            AlertType::Hourly   => self::HoursOnTask,
            AlertType::Estimate => self::TaskEstimate,
            AlertType::Idle     => self::IdleTime,
        };
    }

    public function hasTask(): bool
    {
        return $this !== self::IdleTime;
    }
}
