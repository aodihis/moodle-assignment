<?php

declare(strict_types=1);

namespace App\Tests;

/** The MCP server over stdio, as a client starts it. */
final class McpStdioTest extends ImportTestCase
{
    public function testAppliesOnlyWhatWasPreviewed(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));

        $server = proc_open(
            [PHP_BINARY, '-c', '/usr/local/etc/api.ini', __DIR__ . '/../bin/mcp'],
            [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
            $pipes,
            env_vars: [...getenv(), 'DB_NAME' => self::DATABASE]
        );

        self::assertIsResource($server);

        try {
            $this->send($pipes[0], 'initialize', [
                'protocolVersion' => '2025-03-26',
                'capabilities' => new \stdClass(),
                'clientInfo' => ['name' => 'test', 'version' => '1']
            ]);
            $this->receive($pipes[1]);
            fwrite($pipes[0], json_encode([
                'jsonrpc' => '2.0',
                'method' => 'notifications/initialized'
            ])
                . "\n");

            $guess = 'made-up';

            $refused = $this->call($pipes, 'apply_import', [
                'path' => $this->path,
                'token' => $guess
            ]);

            $stored = $this->stored();
            $preview = $this->call($pipes, 'preview_import', ['path' => $this->path]);
            $previewed = $this->stored();

            $applied = $this->call($pipes, 'apply_import', [
                'path' => $this->path,
                'token' => $preview['structuredContent']['token']
            ]);
        } finally {
            fclose($pipes[0]);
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
     * @param array{0: resource, 1: resource} $pipes
     * @param array<string, string> $arguments
     *
     * @return array<string, mixed> the tool's result
     */
    private function call(array $pipes, string $tool, array $arguments): array
    {
        $this->send($pipes[0], 'tools/call', ['name' => $tool, 'arguments' => $arguments]);

        return $this->receive($pipes[1]);
    }

    /**
     * @param resource $input
     * @param array<string, mixed> $params
     */
    private function send($input, string $method, array $params): void
    {
        fwrite($input, json_encode([
            'jsonrpc' => '2.0',
            'id' => 1,
            'method' => $method,
            'params' => $params
        ], JSON_THROW_ON_ERROR)
            . "\n");
    }

    /**
     * @param resource $output
     *
     * @return array<string, mixed> the result of the next response
     */
    private function receive($output): array
    {
        stream_set_timeout($output, seconds: 10);

        $line = fgets($output);

        self::assertIsString($line, 'The server did not answer');

        return json_decode($line, associative: true, flags: JSON_THROW_ON_ERROR)['result'];
    }
}
