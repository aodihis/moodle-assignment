<?php

declare(strict_types=1);

namespace App\Tests;

use App\Logger\JsonLogger;
use PHPUnit\Framework\TestCase;

final class JsonLoggerTest extends TestCase
{
    public function testWritesOneJsonObjectPerLine(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), prefix: 'log');
        $logger = new JsonLogger($file);

        $logger->info('Started', ['id' => 1]);
        $logger->error('Failed');

        $lines = file($file, FILE_IGNORE_NEW_LINES);
        unlink($file);
        self::assertIsArray($lines);
        self::assertCount(2, $lines);

        $entry = json_decode($lines[0], associative: true, flags: JSON_THROW_ON_ERROR);
        self::assertIsArray($entry);
        self::assertSame('info', $entry['level']);
        self::assertSame('Started', $entry['message']);
        self::assertSame(['id' => 1], $entry['context']);
        self::assertArrayHasKey('time', $entry);
    }
}
