<?php

declare(strict_types=1);

namespace App\Support\Assistant\Llm;

use RuntimeException;

/** The model could not answer. $retryable: a later attempt may work (timeout, overload, rate limit). */
final class LlmException extends RuntimeException
{
    public function __construct(string $message, public readonly bool $retryable = false, ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
