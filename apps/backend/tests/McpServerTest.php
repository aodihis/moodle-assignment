<?php

declare(strict_types=1);

namespace App\Tests;

/** The MCP server at `/mcp`, behind PHP's built-in server. */
final class McpServerTest extends ImportTestCase
{
    private const string ADDRESS = '127.0.0.1:8766';

    public function testAppliesOnlyWhatWasPreviewedOverHttp(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));

        $server = proc_open(
            [PHP_BINARY, '-S', self::ADDRESS, __DIR__ . '/../bin/server.php'],
            [2 => ['pipe', 'w']],
            $pipes,
            env_vars: [...getenv(), 'DB_NAME' => self::DATABASE]
        );

        self::assertIsResource($server);

        try {
            self::assertStringContainsString('started', (string) fgets($pipes[2]));

            $guess = 'made-up';
            $refused = $this->call('apply_import', ['path' => $this->path, 'token' => $guess]);
            $stored = $this->stored();
            $preview = $this->call('preview_import', ['path' => $this->path]);
            $previewed = $this->stored();

            $applied = $this->call('apply_import', [
                'path' => $this->path,
                'token' => $preview['structuredContent']['token']
            ]);
        } finally {
            proc_terminate($server);
            proc_close($server);
        }

        self::assertTrue($refused['isError']);
        self::assertStringContainsString('Preview the file', $refused['content'][0]['text']);
        self::assertSame([0, 0], [$stored, $previewed]);
        self::assertSame(1, $preview['structuredContent']['rows']);
        self::assertSame(1, $applied['structuredContent']['rows']);
        self::assertSame(1, $this->stored());
    }

    /**
     * @param array<string, string> $arguments
     *
     * @return array<string, mixed> the tool's result
     */
    private function call(string $tool, array $arguments): array
    {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => "Content-Type: application/json\r\nAccept: application/json, text/event-stream",
            'content' => json_encode([
                'jsonrpc' => '2.0',
                'id' => 1,
                'method' => 'tools/call',
                'params' => ['name' => $tool, 'arguments' => $arguments]
            ], JSON_THROW_ON_ERROR),
            'ignore_errors' => true
        ]]);

        $body = (string) file_get_contents('http://' . self::ADDRESS . '/mcp', context: $context);

        return json_decode($body, associative: true, flags: JSON_THROW_ON_ERROR)['result'];
    }
}
