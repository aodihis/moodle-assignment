<?php

declare(strict_types=1);

namespace App\Modules\Import;

use App\Contract\ValidationError;
use App\Contract\ValidationException;
use Closure;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The HTTP API of imports.
 *
 * @phpstan-type Response array{int, array<string, string>, Closure(resource): void}
 */
final readonly class Router
{
    private const string PATH =
        '#^/api/imports(?:/(?<id>[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})'
            . '(?:/(?<action>rows|apply|rejects\.csv))?)?\z#';
    private const array METHODS = [
        'upload' => 'POST',
        'preview' => 'GET',
        'rows' => 'GET',
        'apply' => 'POST',
        'rejects.csv' => 'GET'
    ];
    private const array STATUSES = [
        'not_found' => 404,
        'already_applied' => 409,
        'data_changed' => 409,
        'file_too_large' => 413,
        'invalid_file' => 422,
        'tables_missing' => 503
    ];

    private Schema $schema;

    public function __construct(
        private Service $service,
        private LoggerInterface $logger
    ) {
        $this->schema = new Schema();
    }

    /**
     * @param array<array-key, mixed> $query
     * @param array<array-key, mixed> $files as PHP fills `$_FILES`
     *
     * @return Response the status, the headers and a writer of the body
     */
    public function handle(string $method, string $path, array $query, array $files): array
    {
        if (preg_match(self::PATH, $path, $route) !== 1) {
            return $this->error(404, 'not_found', 'There is nothing at this address.');
        }

        $id = $route['id'] ?? '';
        $action = $route['action'] ?? ($id === '' ? 'upload' : 'preview');

        if ($method !== self::METHODS[$action]) {
            return $this->error(
                405,
                'method_not_allowed',
                'This address does not take that method.'
            );
        }

        try {
            return match ($action) {
                'upload' => $this->upload($files),
                'preview' => $this->json(200, $this->service->summarise($id)),
                'rows' => $this->rows($id, $query),
                'apply' => $this->apply($id, $query),
                default => $this->rejects($id)
            };
        } catch (ValidationException $exception) {
            return $this->error(
                422,
                'validation_failed',
                'The request is not valid.',
                $exception->errors
            );
        } catch (Refusal $refusal) {
            return $this->error(
                self::STATUSES[$refusal->reason],
                $refusal->reason,
                $refusal->getMessage(),
                beside: $refusal->data
            );
        } catch (Throwable $exception) {
            $this->logger->error('Request failed', ['error' => $exception->getMessage()]);

            return $this->error(500, 'internal_error', 'The server failed. See its log.');
        }
    }

    /**
     * @param array<array-key, mixed> $files
     *
     * @return Response
     */
    private function upload(array $files): array
    {
        $preview = $this->service->preview($this->schema->upload($files));
        $this->logger->info('Import previewed', [
            'id' => $preview['id'],
            'rows' => $preview['rows']
        ]);

        return $this->json(201, $preview);
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return Response
     */
    private function rows(string $id, array $query): array
    {
        [$filter, $page] = $this->schema->rowsQuery($query);

        return $this->json(200, $this->service->rows($id, $filter, $page));
    }

    /**
     * @param array<array-key, mixed> $query
     *
     * @return Response
     */
    private function apply(string $id, array $query): array
    {
        $revision = $this->schema->applyQuery($query);
        $waited = false;

        $done = $this->service->applyPreview($id, $revision, static function () use (
            &$waited
        ): void {
            $waited = true;
        });

        $this->logger->info('Import applied', ['id' => $id, 'rows' => $done['rows']]);

        return $this->json(200, [...$done, 'waited' => $waited]);
    }

    /** @return Response */
    private function rejects(string $id): array
    {
        [$header, $rows] = $this->service->rejects($id);

        return [
            200,
            [
                'Content-Type' => 'text/csv; charset=utf-8',
                'Content-Disposition' => 'attachment; filename="rejects.csv"'
            ],
            static function (mixed $out) use ($header, $rows): void {
                new Report()->rejects($header, $rows, $out);
            }
        ];
    }

    /**
     * @param list<ValidationError> $details
     * @param array<string, mixed>  $beside  further fields of the body
     *
     * @return Response
     */
    private function error(
        int $status,
        string $code,
        string $message,
        array $details = [],
        array $beside = []
    ): array {
        return $this->json($status, [
            'error' => ['code' => $code, 'message' => $message, 'details' => $details],
            ...$beside
        ]);
    }

    /**
     * Bytes that are not UTF-8, which a rejected row may hold, are replaced.
     *
     * @param array<string, mixed> $data
     *
     * @return Response
     */
    private function json(int $status, array $data): array
    {
        $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE);

        return [
            $status,
            ['Content-Type' => 'application/json'],
            static function (mixed $out) use ($body): void {
                fwrite($out, $body);
            }
        ];
    }
}
