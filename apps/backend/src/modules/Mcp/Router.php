<?php

declare(strict_types=1);

namespace App\Modules\Mcp;

use Mcp\Server\Server;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Log\LoggerInterface;

/** The MCP server over Streamable HTTP, at `/mcp`. */
final readonly class Router
{
    public function __construct(
        private Tools $tools,
        private LoggerInterface $logger
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        /** @var ResponseInterface */
        return Server::builder()
            ->setServerInfo('Enrolment Sync', '1.0.0')
            ->setLogger($this->logger)
            ->addTool(
                [$this->tools, 'preview'],
                name: 'preview_import',
                description: 'Use this first, whenever the user wants to import or load an enrolments CSV file, or to see what an import would change. It reads the file and reports how many rows would be created, updated, left unchanged, skipped or in conflict, and why. It changes nothing. It returns a token that apply_import needs, so show the counts to the user before applying.'
            )
            ->addTool(
                [$this->tools, 'apply'],
                name: 'apply_import',
                description: 'Use this only after preview_import, once the user has seen the counts and agreed to import. It writes the previewed enrolments to the database. It needs the same path and the token preview_import returned for that file, and it refuses if the file or the data changed since the preview.'
            )
            ->build()
            ->run(new StreamableHttpTransport($request));
    }
}
