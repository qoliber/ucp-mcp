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

class ServerCard
{
    public const PATH = Settings::ENDPOINT . '/server-card';
    public const MEDIA_TYPE = 'application/mcp-server-card+json';
    public const NAME = 'com.qoliber/ucp-catalog';
    public const VERSION = '1.0.0';
    public const PROTOCOL_VERSION = '2026-07-28';

    private const SCHEMA = 'https://static.modelcontextprotocol.io/schemas/v1/server-card.schema.json';
    private const TRANSPORT = 'streamable-http';

    /**
     * Describe the server and optional draft compatibility fields.
     *
     * @param string $endpoint
     * @param bool $legacy
     * @return array<string,mixed>
     */
    public function getDocument(string $endpoint, bool $legacy): array
    {
        $card = [
            '$schema' => self::SCHEMA,
            'name' => self::NAME,
            'title' => 'Qoliber UCP Catalog',
            'version' => self::VERSION,
            'description' => 'Search the public catalog and look up products and variants using UCP.',
            'remotes' => [[
                'type' => self::TRANSPORT,
                'url' => $endpoint,
                'supportedProtocolVersions' => [self::PROTOCOL_VERSION, '2025-11-25'],
            ]],
        ];

        if (!$legacy) {
            return $card;
        }

        $tools = [];
        foreach (CatalogTools::definitions() as $name => $definition) {
            $tools[] = [
                'name' => $name,
                'description' => $definition['description'],
                'inputSchema' => $definition['inputSchema'],
            ];
        }

        return $card + [
            'protocolVersion' => self::PROTOCOL_VERSION,
            'serverInfo' => ['name' => self::NAME, 'version' => self::VERSION],
            'transport' => ['type' => self::TRANSPORT, 'endpoint' => $endpoint],
            'authentication' => ['required' => false],
            'capabilities' => ['tools' => new \stdClass()],
            'tools' => $tools,
        ];
    }
}
