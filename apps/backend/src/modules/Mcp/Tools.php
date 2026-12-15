<?php

declare(strict_types=1);

namespace App\Modules\Mcp;

use App\Modules\Import\Service;
use Closure;
use Mcp\Server\Exception\ToolCallException;
use RuntimeException;
use SensitiveParameter;

/** The import as MCP tools, applying only what a token's preview showed. */
final readonly class Tools
{
    private const string SHAPE = '#^(?<id>[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12})\.(?<revision>\d+)\.(?<fingerprint>[0-9a-f]{64})\z#';

    public function __construct(
        private Service $service
    ) {
    }

    /**
     * Shows what importing a CSV file would do, changes nothing and returns a token for apply_import.
     *
     * @param string $path the CSV file, as this server sees it
     *
     * @return array{token: string, rows: int, counts: list<array{action: string, reason: string, count: int}>}
     *
     * @throws ToolCallException
     */
    public function preview(string $path): array
    {
        $fingerprint = $this->fingerprint($path);
        $preview = $this->refusing(fn(): array => $this->service->preview($path));

        return [
            'token' => "{$preview['id']}.{$preview['revision']}.{$fingerprint}",
            'rows' => $preview['rows'],
            'counts' => $preview['counts']
        ];
    }

    /**
     * Imports what preview_import showed. Refused without its token, or if the file or data changed.
     *
     * @param string $path  the same CSV file that was previewed
     * @param string $token the token preview_import returned for it
     *
     * @return array{rows: int, counts: list<array{action: string, reason: string, count: int}>}
     *
     * @throws ToolCallException
     */
    public function apply(string $path, #[SensitiveParameter] string $token): array
    {
        if (preg_match(self::SHAPE, $token, $parts) !== 1) {
            throw new ToolCallException('Preview the file with preview_import to get a token.');
        }

        if (!hash_equals($parts['fingerprint'], $this->fingerprint($path))) {
            throw new ToolCallException(
                'The token is for another file, or the file changed. Preview it again.'
            );
        }

        return $this->refusing(fn(): array => $this->service->applyPreview(
            $parts['id'],
            (int) $parts['revision'],
            static function (): void {}
        ));
    }

    /** @throws ToolCallException */
    private function fingerprint(string $path): string
    {
        $hash = is_file($path) ? hash_file('sha256', $path) : false;

        return $hash === false
            ? throw new ToolCallException("Cannot read the file: {$path}")
            : $hash;
    }

    /**
     * Shows the client why the import refused, which the SDK otherwise hides.
     *
     * @template T
     *
     * @param Closure(): T $call
     *
     * @return T
     *
     * @throws ToolCallException
     */
    private function refusing(Closure $call): mixed
    {
        try {
            return $call();
        } catch (RuntimeException $exception) {
            throw new ToolCallException($exception->getMessage(), previous: $exception);
        }
    }
}
