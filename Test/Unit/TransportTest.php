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

use Laminas\Http\Headers;
use Magento\Framework\App\Request\Http;
use PHPUnit\Framework\TestCase;
use Qoliber\UcpMcp\Model\CatalogTools;
use Qoliber\UcpMcp\Model\Transport;

class TransportTest extends TestCase
{
    /** @var list<string> */
    private array $strategies;

    protected function setUp(): void
    {
        parent::setUp();
        // Magento's unit factory generator invents optional PSR-17 classes during class_exists probes.
        $this->strategies = [];
        foreach (\Http\Discovery\Psr17FactoryDiscovery::getStrategies() as $strategy) {
            $this->strategies[] = $strategy;
        }
        \Http\Discovery\Psr17FactoryDiscovery::prependStrategy(GuzzleDiscoveryStrategy::class);
    }

    protected function tearDown(): void
    {
        \Http\Discovery\Psr17FactoryDiscovery::setStrategies($this->strategies);
        parent::tearDown();
    }

    /** @dataProvider origins */
    #[\PHPUnit\Framework\Attributes\DataProvider('origins')]
    public function testCanonicalHostAndOriginPolicy(string $host, ?string $origin, int $status): void
    {
        $headers = new Headers();
        if ($origin !== null) {
            $headers->addHeaderLine('Origin', $origin);
        }
        $request = $this->createMock(Http::class);
        $request->expects(self::never())->method('getHeaders');
        $request->method('getHeader')->willReturnCallback(static function (string $name) use ($headers): string|false {
            $header = $headers->get($name);
            return $header === false ? false : $header->getFieldValue();
        });
        $request->method('getHttpHost')->willReturn($host);
        $request->method('getMethod')->willReturn('GET');
        $request->expects(self::never())->method('getContent');
        $transport = new Transport($this->createMock(CatalogTools::class));
        self::assertSame($status, $transport->run($request, 'https://store.example/ucp/mcp', 1)->getStatusCode());
    }

    /** @return list<array{string, ?string, int}> */
    public static function origins(): array
    {
        return [
            ['store.example', null, 405],
            ['STORE.EXAMPLE:443', 'https://store.example:443', 405],
            ['store.example', 'http://store.example', 403],
            ['store.example', 'https://store.example:444', 403],
            ['store.example', 'https://evil.example', 403],
            ['evil.example', null, 403],
        ];
    }

    public function testPostDoesNotEagerlyBufferTheMagentoRequestBody(): void
    {
        $headers = new Headers();
        $headers->addHeaderLine('Content-Type', 'application/json');
        $headers->addHeaderLine('Accept', 'application/json, text/event-stream');
        $headers->addHeaderLine('MCP-Protocol-Version', '2025-11-25');
        $request = $this->createMock(Http::class);
        $request->expects(self::never())->method('getHeaders');
        $request->method('getHeader')->willReturnCallback(static function (string $name) use ($headers): string|false {
            $header = $headers->get($name);
            return $header === false ? false : $header->getFieldValue();
        });
        $request->method('getHttpHost')->willReturn('store.example');
        $request->method('getMethod')->willReturn('POST');
        $request->expects(self::never())->method('getContent');
        $transport = new Transport($this->createMock(CatalogTools::class));
        // CLI php://input is empty: the SDK should return a parse error, without asking Magento to buffer it.
        self::assertSame(400, $transport->run($request, 'https://store.example/ucp/mcp', 1)->getStatusCode());
    }
    public function testMalformedProtocolHeaderReturnsAClientError(): void
    {
        $request = $this->createMock(Http::class);
        $request->expects(self::never())->method('getHeaders');
        $request->expects(self::never())->method('getContent');
        $request->method('getHeader')->willReturnCallback(static function (string $name): bool {
            if ($name === 'Origin') {
                throw new \Laminas\Http\Header\Exception\InvalidArgumentException('Invalid header bytes.');
            }
            return false;
        });
        $transport = new Transport($this->createMock(CatalogTools::class));
        $response = $transport->run($request, 'https://store.example/ucp/mcp', 1);
        self::assertSame(400, $response->getStatusCode());
        self::assertSame(-32600, json_decode((string) $response->getBody(), true)['error']['code']);
    }
}
