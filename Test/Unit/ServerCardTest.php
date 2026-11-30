<?php

/**
 * Qoliber Open Source Software
 *
 * @package   Qoliber_UcpMcp
 * @copyright Copyright (c) 2026 Qoliber (https://qoliber.com)
 * @license   MIT, see LICENSE.md
 */

declare(strict_types=1);

namespace Qoliber\UcpMcp\Test\Unit;

use PHPUnit\Framework\TestCase;
use Qoliber\UcpMcp\Model\CatalogTools;
use Qoliber\UcpMcp\Model\ServerCard;

class ServerCardTest extends TestCase
{
    public function testCompatibilityCardDescribesPublicAuthenticationAndRuntimeTools(): void
    {
        $endpoint = 'https://store.example/en/ucp/mcp';
        $card = (new ServerCard())->getDocument($endpoint, true);
        self::assertSame(['required' => false], $card['authentication'] ?? null);
        self::assertSame($endpoint, $card['transport']['endpoint']);
        self::assertSame($endpoint, $card['remotes'][0]['url']);
        self::assertSame(array_keys(CatalogTools::definitions()), array_column($card['tools'], 'name'));
    }

    public function testCanonicalCardLeavesToolDiscoveryToTheProtocol(): void
    {
        $card = (new ServerCard())->getDocument('https://store.example/ucp/mcp', false);
        self::assertArrayNotHasKey('tools', $card);
        self::assertSame(['2026-07-28', '2025-11-25'], $card['remotes'][0]['supportedProtocolVersions']);
    }
}
