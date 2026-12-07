<?php

declare(strict_types=1);

namespace App\Support\Assistant\Tools;

use RuntimeException;

/** An expected tool failure; the message is shown to the model, so it must not leak internals. */
final class ToolError extends RuntimeException {}
