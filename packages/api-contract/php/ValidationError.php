<?php

declare(strict_types=1);

namespace App\Contract;

final readonly class ValidationError
{
    public function __construct(
        /** JSON Pointer to the invalid value, "" for the root. */
        public string $path,
        public string $keyword,
        public string $message
    ) {
    }
}
