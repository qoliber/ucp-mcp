<?php

/**
 * Qoliber Open Source Software
 *
 * @package   Qoliber_UcpMcp
 * @copyright Copyright (c) 2026 Qoliber (https://qoliber.com)
 * @license   MIT, see LICENSE.md
 */

declare(strict_types=1);

namespace Qoliber\UcpMcp\Model;

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\LazyOpenStream;
use GuzzleHttp\Psr7\ServerRequest;
use GuzzleHttp\Psr7\Response;
use Magento\Framework\App\Request\Http;
use Mcp\Schema\ServerCapabilities;
use Mcp\Schema\ToolAnnotations;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use Mcp\Server\Server;
use Mcp\Server\Transport\Http\Middleware\CorsMiddleware;
use Mcp\Server\Transport\Http\Middleware\DnsRebindingProtectionMiddleware;
use Mcp\Server\Transport\StreamableHttpTransport;
use Psr\Http\Message\ResponseInterface;

class Transport
{
    public const MAX_REQUEST_BYTES = 81920;

    /**
     * Initialize the shared anonymous catalog tools.
     *
     * @param CatalogTools $tools
     */
    public function __construct(private readonly CatalogTools $tools)
    {
    }

    /**
     * Build a stateless SDK server from bounded protocol inputs.
     *
     * @param Http $request
     * @param string $endpoint
     * @param int $storeId
     */
    public function run(Http $request, string $endpoint, int $storeId): ResponseInterface
    {
        $handler = new ToolRequestHandler($this->tools, new SchemaValidator(), $storeId);
        $builder = Server::builder()
            ->setServerInfo(ServerCard::NAME, ServerCard::VERSION)
            ->setCapabilities(new ServerCapabilities(tools: true, resources: false, prompts: false))
            ->addRequestHandler($handler);

        foreach (CatalogTools::definitions() as $name => $tool) {
            $builder->addTool(
                fn ($meta, $catalog): array => $this->tools->call($name, $meta, $catalog, $storeId),
                name: $name,
                description: $tool['description'],
                annotations: new ToolAnnotations(readOnlyHint: true, destructiveHint: false, openWorldHint: false),
                inputSchema: $tool['inputSchema'],
                outputSchema: ['type' => 'object', 'required' => ['ucp']],
            );
        }

        $factory = new HttpFactory();
        try {
            $headers = [];
            foreach (['Host', 'Origin', 'Content-Type', 'Content-Length', 'Accept', 'MCP-Protocol-Version',
                'Mcp-Session-Id', 'Mcp-Method', 'Mcp-Name', 'Last-Event-ID'] as $name) {
                $value = $request->getHeader($name);
                if ($value !== false) {
                    $headers[$name] = (string) $value;
                }
            }
            $headers['Host'] = $request->getHttpHost(false);
            // Avoid another eager copy; nginx/PHP may already have buffered the incoming body.
            $psrRequest = new ServerRequest(
                $request->getMethod(),
                $endpoint,
                $headers,
                new LazyOpenStream('php://input', 'rb'),
            );
        } catch (\InvalidArgumentException) {
            return new Response(400, ['Content-Type' => 'application/json'], json_encode([
                'jsonrpc' => '2.0', 'id' => null,
                'error' => ['code' => -32600, 'message' => 'Invalid HTTP request headers.'],
            ], JSON_THROW_ON_ERROR));
        }
        $transport = new StreamableHttpTransport(
            request: $psrRequest,
            responseFactory: $factory,
            streamFactory: $factory,
            middleware: [
                new CorsMiddleware(),
                new DnsRebindingProtectionMiddleware(
                    // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Endpoint already passed canonical HTTPS validation.
                    allowedHosts: [(string) parse_url($endpoint, PHP_URL_HOST)],
                    responseFactory: $factory,
                    streamFactory: $factory,
                ),
                new LegacyMethodErrors($factory, $factory),
            ],
            maxBodyBytes: self::MAX_REQUEST_BYTES,
        );

        $response = $builder->build()->run($transport);
        return $handler->getHttpStatus() === 200 ? $response : $response->withStatus($handler->getHttpStatus());
    }
}
