<?php

declare(strict_types = 1);

namespace App\Support;

use Carbon\CarbonInterface;

/** A request's days as members read them in messages: "Tue, Dec 29, 2026" or "Tue, Dec 29, 2026 – Thu, Dec 31, 2026". */
final class PtoPeriodLabel
{
    public static function format(CarbonInterface $from, CarbonInterface $to): string
    {
        $first = $from->copy()->locale(app()->getLocale())->isoFormat(DateFormat::DAY_LABEL);

        if ($from->isSameDay($to)) {
            return $first;
        }

        return $first . ' – ' . $to->copy()->locale(app()->getLocale())->isoFormat(DateFormat::DAY_LABEL);
    }
}
