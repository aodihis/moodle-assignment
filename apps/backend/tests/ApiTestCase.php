<?php

declare(strict_types=1);

namespace App\Tests;

use App\Contract\SchemaValidator;
use App\Modules\Import\Router;
use Psr\Log\NullLogger;

/** Calls the API in process, and holds every JSON answer to its contract. */
abstract class ApiTestCase extends ImportTestCase
{
    protected const string UNKNOWN = '00000000-0000-0000-0000-000000000000';

    protected function upload(string ...$rows): object
    {
        $this->write(...$rows);
        $response = $this->send('POST', '/api/imports', files: $this->file());

        return $this->checked(201, 'imports/preview', $response);
    }

    /** @return array<string, array{error: int, tmp_name: string}> */
    protected function file(): array
    {
        return ['file' => ['error' => UPLOAD_ERR_OK, 'tmp_name' => $this->path]];
    }

    /** @param array{int, array<string, string>, string} $response */
    protected function checked(int $status, string $schema, array $response): object
    {
        self::assertSame($status, $response[0], $response[2]);
        $body = json_decode($response[2], flags: JSON_THROW_ON_ERROR);
        self::assertSame([], new SchemaValidator()->validate($schema, $body));

        return $body;
    }

    protected function stored(): mixed
    {
        return $this->connect(self::DATABASE)->fetchOne('SELECT count(*) FROM enrolments');
    }

    /**
     * @param array<string, string> $query
     * @param array<string, mixed>  $files
     *
     * @return array{int, array<string, string>, string} the status, headers and body
     */
    protected function send(
        string $method,
        string $path,
        array $query = [],
        array $files = [],
        string $database = self::DATABASE
    ): array {
        $router = new Router($this->service($database), new NullLogger());
        [$status, $headers, $body] = $router->handle($method, $path, $query, $files);
        $out = fopen('php://temp', mode: 'w+b');
        self::assertIsResource($out);
        $body($out);

        return [$status, $headers, (string) stream_get_contents($out, offset: 0)];
    }

    /** @return array{int, array<string, string>, string} */
    protected function applyOf(string $id, int $revision = 1): array
    {
        return $this->send('POST', "/api/imports/{$id}/apply", ['revision' => (string) $revision]);
    }

    /** @param array<string, string> $query */
    protected function rows(string $id, array $query = []): object
    {
        $response = $this->send('GET', "/api/imports/{$id}/rows", $query);

        return $this->checked(200, 'imports/rows', $response);
    }

    /** @return list<string> */
    protected function counts(object $summary): array
    {
        return array_map(
            static fn(object $count): string => "{$count->action} {$count->reason} {$count->count}",
            $summary->counts
        );
    }

    /** @param array{int, array<string, string>, string} $response */
    protected function assertError(int $status, string $code, array $response): void
    {
        self::assertSame(
            $code,
            $this->checked($status, 'errors/error-response', $response)->error->code
        );
    }
}
