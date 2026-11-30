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

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Store\Model\Store;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;
use Qoliber\Ucp\Model\Config;
use Qoliber\UcpMcp\Model\Settings;

class SettingsTest extends TestCase
{
    /** @dataProvider endpoints */
    #[\PHPUnit\Framework\Attributes\DataProvider('endpoints')]
    public function testEndpointRequiresBothScopedFlagsAndACanonicalHttpsBase(
        bool $baseEnabled,
        bool $mcpEnabled,
        string $base,
        ?string $expected,
        bool $secure = true,
    ): void {
        $store = $this->createMock(Store::class);
        $store->method('getId')->willReturn(7);
        $store->method('getBaseUrl')->willReturn($base);
        $stores = $this->createMock(StoreManagerInterface::class);
        $stores->method('getStore')->willReturn($store);
        $config = $this->createMock(ScopeConfigInterface::class);
        $config->method('isSetFlag')->with(Settings::XML_PATH_ENABLED, 'store', 7)->willReturn($mcpEnabled);
        $ucp = $this->createMock(Config::class);
        $ucp->method('isEnabled')->with(7)->willReturn($baseEnabled);
        $request = $this->createMock(Http::class);
        $request->method('isSecure')->willReturn($secure);
        self::assertSame($expected, (new Settings($stores, $config, $ucp, $request))->getEndpoint());
    }

    /** @return list<array{bool, bool, string, ?string, bool?}> */
    public static function endpoints(): array
    {
        return [
            [true, true, 'https://store.example/', null, false],
            [true, true, 'https://store.example/en/', 'https://store.example/en/ucp/mcp'],
            [false, true, 'https://store.example/', null],
            [true, false, 'https://store.example/', null],
            [true, true, 'http://store.example/', null],
            [true, true, 'https://user:secret@store.example/', null],
            [true, true, 'https://store.example/?store=7', null],
            [true, true, 'https://store.example/#fragment', null],
        ];
    }
}
