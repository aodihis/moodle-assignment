<?php

declare(strict_types=1);

namespace App\Tests;

use App\Db\ImportRepository;

/** The API behind PHP's built-in server. */
final class ImportServerTest extends ApiTestCase
{
    private const string ADDRESS = '127.0.0.1:8765';

    public function testServesAnUploadAndAnApplyThatWaits(): void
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
            $id = $this->post((string) file_get_contents($this->path));
            $response = $this->applyWhileLocked($id);
        } finally {
            proc_terminate($server);
            proc_close($server);
        }

        self::assertStringContainsString('"waited":true', $response);
        self::assertSame(1, $this->stored());
    }

    /** @return string the id of the import */
    private function post(string $csv): string
    {
        $context = stream_context_create(['http' => [
            'method' => 'POST',
            'header' => 'Content-Type: multipart/form-data; boundary=x',
            'content' =>
                "--x\r\nContent-Disposition: form-data; name=\"file\"; filename=\"a.csv\""
                    . "\r\n\r\n{$csv}\r\n--x--\r\n"
        ]]);

        $body = file_get_contents('http://' . self::ADDRESS . '/api/imports', context: $context);

        return json_decode((string) $body)->id;
    }

    /** Sends an apply while this test holds the import lock, and lets go once it is waiting. */
    private function applyWhileLocked(string $id): string
    {
        $repository = new ImportRepository($this->connect(self::DATABASE));
        $watcher = $this->connect(self::DATABASE);
        $socket = stream_socket_client('tcp://' . self::ADDRESS);
        self::assertIsResource($socket);

        $repository->transaction(function () use ($repository, $watcher, $socket, $id): void {
            $repository->lock(static function (): void {});
            fwrite(
                $socket,
                "POST /api/imports/{$id}/apply?revision=1 HTTP/1.0\r\nContent-Length: 0\r\n\r\n"
            );
            $this->awaitLockWait($watcher);
        });

        return (string) stream_get_contents($socket);
    }
}
