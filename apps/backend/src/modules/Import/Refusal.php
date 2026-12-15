<?php

declare(strict_types=1);

namespace App\Modules\Import;

use RuntimeException;

/** Why the module refuses a request, as a code callers can act on. */
final class Refusal extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $message
    ) {
        parent::__construct($message);
    }
}
