<?php

declare(strict_types = 1);

namespace App\Exceptions\Reports;

use RuntimeException;

/**
 * The output stream a CSV download writes to could not be opened.
 */
class CsvOutputStreamUnavailable extends RuntimeException {}
