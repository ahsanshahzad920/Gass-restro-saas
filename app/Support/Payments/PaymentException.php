<?php

declare(strict_types=1);

namespace App\Support\Payments;

use RuntimeException;

/** A restaurant payment provider said no (bad keys, declined, unreachable). The message is safe to show. */
final class PaymentException extends RuntimeException {}
