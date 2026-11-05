<?php

declare(strict_types = 1);

namespace App\Support;

/**
 * The trigger values an alert can take. Validation and the alert form both read these lists.
 */
final class AlertTriggerOptions
{
    /** Hours on a task: "Repeat every", in hours. */
    public const array EVERY_HOURS = ['0.5', '1', '2', '3', '4', '6', '8', '12', '16', '20'];

    public const string DEFAULT_EVERY_HOURS = '1';

    /** Task estimate: "Notify at", as percentages of the estimate. */
    public const array THRESHOLDS = [10, 25, 50, 75, 80, 90, 100, 110, 125, 150, 200];

    public const array DEFAULT_THRESHOLDS = [50, 80, 100];

    /** Idle time: "Idle time passes", as percentages of the time tracked today. */
    public const array IDLE_PERCENTS = [20, 25, 30, 40, 50];

    public const int DEFAULT_IDLE_PERCENT = 20;

    /** Idle time: "Start checking after", in hours tracked. */
    public const array IDLE_AFTER_HOURS = ['0.5', '1', '2', '3', '4', '6'];

    public const string DEFAULT_IDLE_AFTER_HOURS = '2';
}
