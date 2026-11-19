<?php

declare(strict_types = 1);

namespace App\Actions\Reports;

class SanitizeCsvCell
{
    private const array FORMULA_TRIGGERS = ['=', '+', '-', '@', "\t", "\r"];

    /** Prefixes a cell a spreadsheet could run as a formula so it opens as plain text. */
    public function handle(string $value): string
    {
        return in_array(mb_substr($value, 0, 1), self::FORMULA_TRIGGERS, true) ? "'" . $value : $value;
    }
}
