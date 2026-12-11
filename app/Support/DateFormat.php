<?php

declare(strict_types = 1);

namespace App\Support;

final class DateFormat
{
    /** ISO 8601 instant with a numeric offset, as the desktop tracker sends it (e.g. 2026-09-04T13:00:00+00:00). */
    public const string ISO_8601_OFFSET = 'Y-m-d\TH:i:sP';

    /** Carbon isoFormat pattern for a day shown to people (e.g. Fri, Sep 4, 2026). */
    public const string DAY_LABEL = 'ddd, MMM D, YYYY';
}
