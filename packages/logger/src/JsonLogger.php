<?php

declare(strict_types=1);

namespace App\Logger;

use DateTimeImmutable;
use DateTimeInterface;
use Psr\Log\AbstractLogger;
use Stringable;

/** Writes one JSON object per line. Defaults to stderr, apart from command output. */
final class JsonLogger extends AbstractLogger
{
    public function __construct(
        private readonly string $stream = 'php://stderr'
    ) {
    }

    public function log($level, string|Stringable $message, array $context = []): void
    {
        $entry = [
            'time' => new DateTimeImmutable()->format(DateTimeInterface::RFC3339_EXTENDED),
            'level' => (string) $level,
            'message' => (string) $message,
            'context' => (object) $context
        ];

        file_put_contents(
            $this->stream,
            json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n",
            FILE_APPEND
        );
    }
}
