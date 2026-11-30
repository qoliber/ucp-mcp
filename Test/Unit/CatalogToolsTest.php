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
use Psr\Log\NullLogger;
use Qoliber\Ucp\Model\Catalog;
use Qoliber\Ucp\Model\Config;
use Qoliber\Ucp\Model\InputValidator;
use Qoliber\Ucp\Model\Protocol;
use Qoliber\Ucp\Model\ProtocolException;
use Qoliber\UcpMcp\Model\CatalogTools;
use Qoliber\UcpMcp\Model\ToolError;

class CatalogToolsTest extends TestCase
{
    private const PLATFORM = 'https://platform.example/.well-known/ucp';

    public function testProductDelegatesToTheScopedCatalogAndPreservesBusinessError(): void
    {
        $catalog = $this->createMock(Catalog::class);
        $catalog->expects(self::once())->method('execute')->with('product', ['id' => 'shirt'], 3)
            ->willThrowException(new ProtocolException('selection_unavailable', 'No matching selection.', 200));

        $result = $this->tools($catalog)->call('get_product', $this->meta(), (object) ['id' => 'shirt'], 3);

        self::assertSame('error', $result['ucp']['status']);
        self::assertArrayHasKey(Protocol::LOOKUP, $result['ucp']['capabilities']);
        self::assertSame('selection_unavailable', $result['messages'][0]['code']);
    }

    public function testUnknownProfileFailsBeforeCatalogExecution(): void
    {
        $catalog = $this->createMock(Catalog::class);
        $catalog->expects(self::never())->method('execute');

        try {
            $this->tools($catalog, [])->call('search_catalog', $this->meta(), (object) ['query' => 'shirt'], 3);
            self::fail('An unregistered platform must not enter the catalog.');
        } catch (ToolError $error) {
            self::assertSame(-32001, $error->rpcCode);
            self::assertSame('profile_unreachable', $error->data['code']);
        }
    }

    public function testValidatorStillDistinguishesListsAndIntegerLimits(): void
    {
        $catalog = $this->createMock(Catalog::class);
        $catalog->expects(self::never())->method('execute');
        $tools = $this->tools($catalog);

        foreach ([
            ['lookup_catalog', '{"ids":{"0":"shirt"}}', 'invalid_request'],
            ['search_catalog', '{"query":"shirt","pagination":{"limit":1.0}}', 'invalid_request'],
            [
                'lookup_catalog',
                json_encode(['ids' => array_fill(0, 51, 'shirt')], JSON_THROW_ON_ERROR),
                'request_too_large',
            ],
        ] as [$name, $arguments, $expectedCode]) {
            try {
                $tools->call($name, $this->meta(), json_decode($arguments, false, 32, JSON_THROW_ON_ERROR), 3);
                self::fail('Invalid catalog arguments must not reach the catalog.');
            } catch (ToolError $error) {
                self::assertSame(-32602, $error->rpcCode);
                self::assertSame($expectedCode, $error->data['code']);
            }
        }
    }

    /** @param array<string, mixed>|null $profiles */
    private function tools(Catalog $catalog, ?array $profiles = null): CatalogTools
    {
        $config = $this->createMock(Config::class);
        $config->method('isEnabled')->with(3)->willReturn(true);
        $config->method('profiles')->with(3)->willReturn($profiles ?? [self::PLATFORM => ['ucp' => [
            'version' => Protocol::VERSION,
            'capabilities' => [
                Protocol::SEARCH => [['version' => Protocol::VERSION]],
                Protocol::LOOKUP => [['version' => Protocol::VERSION]],
            ],
        ]]]);

        return new CatalogTools($config, $catalog, new InputValidator(), new Protocol(), new NullLogger());
    }

    private function meta(): \stdClass
    {
        return (object) ['ucp-agent' => (object) ['profile' => self::PLATFORM]];
    }
}
