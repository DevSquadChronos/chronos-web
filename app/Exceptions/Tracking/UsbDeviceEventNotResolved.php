<?php

declare(strict_types = 1);

namespace App\Exceptions\Tracking;

use LogicException;

/**
 * The USB device event of a file snapshot request was read before authorization resolved it.
 */
class UsbDeviceEventNotResolved extends LogicException {}
