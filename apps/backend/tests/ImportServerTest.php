<?php

declare(strict_types=1);

namespace App\Tests;

use App\Db\ImportRepository;
use Closure;

/** The API behind PHP's built-in server, which answers several requests at once. */
final class ImportServerTest extends ApiTestCase
{
    private const string ADDRESS = '127.0.0.1:8765';

    public function testServesAnUploadAndAnApplyThatWaits(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));

        $answers = $this->served(fn(): array => $this->applyWhileLocked(
            $this->uploaded((string) file_get_contents($this->path)),
            times: 1
        ));

        self::assertSame(200, $answers[0][0]);
        self::assertStringContainsString('"waited":true', $answers[0][1]);
        self::assertSame(1, $this->stored());
    }

    public function testAppliesAPreviewOnceWhenAskedTwiceAtOnce(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));

        $answers = $this->served(fn(): array => $this->applyWhileLocked(
            $this->uploaded((string) file_get_contents($this->path)),
            times: 2
        ));

        $statuses = array_column($answers, 0);
        sort($statuses);
        self::assertSame([200, 409], $statuses);
        self::assertStringContainsString('already_applied', $answers[0][1] . $answers[1][1]);
        self::assertSame(1, $this->stored());
    }

    public function testPreviewsWhileAnImportHoldsTheLock(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));
        $csv = (string) file_get_contents($this->path);
        $repository = new ImportRepository($this->connect(self::DATABASE));

        $answer = $this->served(fn(): array => $repository->transaction(function () use (
            $repository,
            $csv
        ): array {
            $repository->lock(static function (): void {});

            return $this->answer($this->sendFile($csv));
        }));

        self::assertSame(201, $answer[0]);
        self::assertSame(1, json_decode($answer[1])->rows);
        self::assertSame(0, $this->stored());
    }

    public function testPreviewsTwoFilesAtOnce(): void
    {
        $this->migrate();
        $this->write($this->row('ada@example.com'));
        $ada = (string) file_get_contents($this->path);
        $this->write($this->row('grace@example.com'), $this->row('alan@example.com'));
        $others = (string) file_get_contents($this->path);

        $answers = $this->served(function () use ($ada, $others): array {
            $sockets = [$this->sendFile($ada), $this->sendFile($others)];

            return array_map($this->answer(...), $sockets);
        });

        self::assertSame([201, 201], array_column($answers, 0));
        self::assertSame(
            [1, 2],
            array_map(static fn(array $answer): int => json_decode($answer[1])->rows, $answers)
        );
        self::assertNotSame(json_decode($answers[0][1])->id, json_decode($answers[1][1])->id);
        self::assertSame(
            2,
            $this->connect(self::DATABASE)->fetchOne('SELECT count(*) FROM imports')
        );
    }

    /**
     * @template T
     *
     * @param Closure(): T $test
     *
     * @return T what the test returns, once the server is stopped
     */
    private function served(Closure $test): mixed
    {
        $server = proc_open(
            [PHP_BINARY, '-S', self::ADDRESS, __DIR__ . '/../bin/server.php'],
            [2 => ['pipe', 'w']],
            $pipes,
            env_vars: [...getenv(), 'DB_NAME' => self::DATABASE, 'PHP_CLI_SERVER_WORKERS' => '4']
        );

        self::assertIsResource($server);

        try {
            self::assertStringContainsString('started', (string) fgets($pipes[2]));

            return $test();
        } finally {
            proc_terminate($server);
            proc_close($server);
        }
    }

    /** @return string the id of the import */
    private function uploaded(string $csv): string
    {
        return json_decode($this->answer($this->sendFile($csv))[1])->id;
    }

    /** @return resource a request that has been sent and not yet answered */
    private function sendFile(string $csv): mixed
    {
        $body =
            "--x\r\nContent-Disposition: form-data; name=\"file\"; filename=\"a.csv\""
            . "\r\n\r\n{$csv}\r\n--x--\r\n";

        return $this->request(
            'POST /api/imports',
            'Content-Type: multipart/form-data; boundary=x',
            $body
        );
    }

    /** @return resource */
    private function request(string $line, string $header = 'Accept: */*', string $body = ''): mixed
    {
        $socket = stream_socket_client('tcp://' . self::ADDRESS);
        self::assertIsResource($socket);
        stream_set_timeout($socket, seconds: 10);
        fwrite(
            $socket,
            "{$line} HTTP/1.0\r\n{$header}\r\nContent-Length: " . strlen($body) . "\r\n\r\n{$body}"
        );

        return $socket;
    }

    /**
     * @param resource $socket
     *
     * @return array{int, string} the status and the body
     */
    private function answer(mixed $socket): array
    {
        $response = (string) stream_get_contents($socket);

        self::assertStringStartsWith('HTTP/', $response, 'The server did not answer in time');

        return [
            (int) substr($response, offset: 9, length: 3),
            substr($response, (int) strpos($response, needle: "\r\n\r\n") + 4)
        ];
    }

    /**
     * Sends applies while this test holds the import lock, and lets go once all are waiting. Each is
     * waiting before the next is sent, so that no worker can accept two of them.
     *
     * @return list<array{int, string}> the answer to each
     */
    private function applyWhileLocked(string $id, int $times): array
    {
        $repository = new ImportRepository($this->connect(self::DATABASE));
        $watcher = $this->connect(self::DATABASE);
        $sockets = [];

        $repository->transaction(function () use (
            $repository,
            $watcher,
            $id,
            $times,
            &$sockets
        ): void {
            $repository->lock(static function (): void {});

            for ($sent = 0; $sent < $times; $sent++) {
                $sockets[] = $this->request("POST /api/imports/{$id}/apply?revision=1");
                $this->awaitLockWait($watcher, $sent + 1);
            }
        });

        return array_map($this->answer(...), $sockets);
    }
}
