<?php

declare(strict_types = 1);

namespace App\Services\TimeDoctor\Exceptions;

use RuntimeException;

/** A record that cannot be imported; the message is safe to show in the import's item list. */
class TimeDoctorRecordRejected extends RuntimeException {}
