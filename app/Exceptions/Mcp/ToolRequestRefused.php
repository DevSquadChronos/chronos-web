<?php

declare(strict_types = 1);

namespace App\Exceptions\Mcp;

use RuntimeException;

/**
 * An assistant's tool call that Chronos refuses; the message is shown to the assistant as the tool error.
 */
class ToolRequestRefused extends RuntimeException {}
