<?php

declare(strict_types=1);

namespace App\Tests;

use Mcp\Server\Exception\ToolCallException;
use App\Modules\Mcp\Tools;

/** The MCP tools never write without a preview of the same file. */
final class McpToolsTest extends ImportTestCase
{
    public function testPreviewCountsEachOutcomeAndWritesNothing(): void
    {
        $this->migrate();
        $this->write(
            $this->row('ada@example.com'),
            $this->row('bob@example.com'),
            $this->row('bad-email')
        );

        $report = new Tools($this->service())->preview($this->path);

        self::assertSame(3, $report['rows']);
        self::assertSame(
            [
                ['action' => 'create', 'reason' => 'ok', 'count' => 2],
                ['action' => 'skip', 'reason' => 'invalid_email', 'count' => 1]
            ],
            $report['counts']
        );
        self::assertSame(0, $this->stored());
    }

    public function testAppliesWhatWasPreviewedWithItsToken(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));
        $tools = new Tools($this->service());

        $report = $tools->apply($this->path, $tools->preview($this->path)['token']);

        self::assertSame(1, $report['rows']);
        self::assertSame(1, $this->stored());
    }

    public function testRefusesWithoutAValidToken(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Preview the file');

        try {
            new Tools($this->service())->apply($this->path, 'made-up');
        } finally {
            self::assertSame(0, $this->stored());
        }
    }

    public function testRefusesATokenForAnotherFile(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));
        $tools = new Tools($this->service());
        $token = $tools->preview($this->path)['token'];
        $this->write($this->row('bob@example.com'));

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('another file');

        try {
            $tools->apply($this->path, $token);
        } finally {
            self::assertSame(0, $this->stored());
        }
    }

    public function testRefusesATokenThatWasAlreadyUsed(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));
        $tools = new Tools($this->service());
        $token = $tools->preview($this->path)['token'];
        $tools->apply($this->path, $token);

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('already been applied');

        $tools->apply($this->path, $token);
    }

    public function testRefusesATokenWhoseIdIsNotAnId(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));
        $tools = new Tools($this->service());
        $token = $tools->preview($this->path)['token'];

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Preview the file');

        $garbled = 'not-an-id' . substr($token, offset: 36);

        $tools->apply($this->path, $garbled);
    }

    public function testRefusesAFileItCannotRead(): void
    {
        $this->migrate();

        $this->expectException(ToolCallException::class);
        $this->expectExceptionMessage('Cannot read the file');

        new Tools($this->service())->preview('/no/such/file.csv');
    }
}
