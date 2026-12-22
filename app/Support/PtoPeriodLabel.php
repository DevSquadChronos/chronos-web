<?php

declare(strict_types = 1);

namespace App\Support;

use Carbon\CarbonInterface;

/** A request's days as members read them in messages: "Tue, Dec 29, 2026" or "Tue, Dec 29, 2026 – Thu, Dec 31, 2026". */
final class PtoPeriodLabel
{
    public static function format(CarbonInterface $from, CarbonInterface $to): string
    {
        if ($from->isSameDay($to)) {
            return self::dayLabel($from);
        }

        return self::dayLabel($from) . ' – ' . self::dayLabel($to);
    }

    private static function dayLabel(CarbonInterface $day): string
    {
        return $day->copy()->locale(app()->getLocale())->isoFormat(DateFormat::DAY_LABEL);
    }
}
