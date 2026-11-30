<?php

/**
 * Qoliber Open Source Software
 *
 * @package   Qoliber_UcpMcp
 * @copyright Copyright (c) 2026 Qoliber (https://qoliber.com)
 * @license   MIT, see LICENSE.md
 */

declare(strict_types=1);

namespace Qoliber\UcpMcp\Plugin;

use Qoliber\Ucp\Model\Protocol;
use Qoliber\UcpMcp\Model\Settings;

class AddMcpTransport
{
    /**
     * Initialize opt-in MCP discovery.
     *
     * @param Settings $settings
     */
    public function __construct(private readonly Settings $settings)
    {
    }

    /**
     * Advertise the optional catalog endpoint in the same UCP profile as the REST service.
     *
     * @param Protocol $subject
     * @param array<string,mixed> $profile
     * @param string $endpoint
     * @return array<string,mixed>
     */
    public function afterProfile(Protocol $subject, array $profile, string $endpoint): array
    {
        $mcpEndpoint = $this->settings->getEndpoint();
        if ($mcpEndpoint === null || $mcpEndpoint !== rtrim($endpoint, '/') . '/mcp') {
            return $profile;
        }

        $specBase = 'https://ucp.dev/' . Protocol::VERSION;
        $profile['ucp']['services']['dev.ucp.shopping'][] = [
            'version' => Protocol::VERSION,
            'transport' => 'mcp',
            'endpoint' => $mcpEndpoint,
            'spec' => $specBase . '/specification/overview',
            'schema' => $specBase . '/services/shopping/mcp.openrpc.json',
        ];

        return $profile;
    }
}
