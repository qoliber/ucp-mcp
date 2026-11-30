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

use GuzzleHttp\Psr7\HttpFactory;
use GuzzleHttp\Psr7\PumpStream;
use GuzzleHttp\Psr7\ServerRequest;
use Http\Discovery\Psr17FactoryDiscovery;
use Mcp\Server\Server;
use Mcp\Server\Transport\StreamableHttpTransport;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;
use Qoliber\UcpMcp\Model\LegacyMethodErrors;
use Qoliber\UcpMcp\Model\Transport;

class SdkCompatibilityTest extends TestCase
{
    /** @var array<class-string> */
    private array $strategies;

    protected function setUp(): void
    {
        parent::setUp();
        $this->strategies = Psr17FactoryDiscovery::getStrategies();
        Psr17FactoryDiscovery::prependStrategy(GuzzleDiscoveryStrategy::class);
    }

    protected function tearDown(): void
    {
        Psr17FactoryDiscovery::setStrategies($this->strategies);
        parent::tearDown();
    }

    /** @dataProvider sdkFrames */
    #[\PHPUnit\Framework\Attributes\DataProvider('sdkFrames')]
    public function testAdapterDiffersOnlyForValidUnknownLegacyMethods(string $body, string $version): void
    {
        $adapted = $this->dispatch($body, $version, true);
        $bare = $this->dispatch($body, $version, false);
        $frame = json_decode($body, true);
        $legacyUnknown = $version === '2025-11-25' && is_array($frame)
            && ($frame['jsonrpc'] ?? '') === '2.0' && ($frame['method'] ?? '') === 'unknown/method'
            && (!array_key_exists('id', $frame) || is_string($frame['id']) || is_int($frame['id']))
            && !array_key_exists('result', $frame) && !array_key_exists('error', $frame)
            && !isset($frame['params']);
        if ($legacyUnknown) {
            $bareError = json_decode((string) $bare->getBody(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame(-32600, $bareError['error']['code'], 'Upstream changed: reevaluate the adapter.');
            if (array_key_exists('id', $frame)) {
                $document = json_decode((string) $adapted->getBody(), true, 512, JSON_THROW_ON_ERROR);
                self::assertSame(-32601, $document['error']['code']);
                self::assertSame($frame['id'], $document['id']);
            } else {
                self::assertSame(202, $adapted->getStatusCode());
                self::assertSame('', (string) $adapted->getBody());
            }
        } else {
            self::assertSame($bare->getStatusCode(), $adapted->getStatusCode());
            self::assertSame((string) $bare->getBody(), (string) $adapted->getBody());
        }
    }

    public function testSdkBoundsAnUnknownLengthNonSeekableStream(): void
    {
        $read = 0;
        $stream = new PumpStream(static function (int $length) use (&$read): string {
            $read += $length;
            return str_repeat(' ', $length);
        });
        $response = $this->dispatch($stream, '2025-11-25', true);
        self::assertSame(413, $response->getStatusCode());
        self::assertGreaterThan(0, $read);
        self::assertLessThanOrEqual(Transport::MAX_REQUEST_BYTES + 8192, $read);
    }

    /** @return list<array{string,string}> */
    public static function sdkFrames(): array
    {
        $frames = [];
        $valid = '{"jsonrpc":"2.0","id":"qa","method":"tools/list"}';
        foreach (['2025-11-25', '2026-07-28'] as $version) {
            foreach (['{', '[]', 'null', '{"jsonrpc":"1.0","method":"unknown/method","id":1}',
                '{"jsonrpc":"2.0","method":"unknown/method","id":null}',
                '{"jsonrpc":"2.0","method":"unknown/method","id":true}',
                '{"jsonrpc":"2.0","method":"unknown/method","id":"qa","result":null}',
                '{"jsonrpc":"2.0","method":"unknown/method","id":"qa","params":false}',
                '{"jsonrpc":"2.0","method":"unknown/method","id":"qa"}',
                '{"jsonrpc":"2.0","method":"unknown/method"}', $valid,
                str_pad($valid, 81920), str_pad($valid, 81921)] as $body) {
                $frames[] = [$body, $version];
            }
        }
        return $frames;
    }

    /**
     * @param string|StreamInterface $body
     * @param string $version
     * @param bool $adapter
     * @return ResponseInterface
     */
    private function dispatch(string|StreamInterface $body, string $version, bool $adapter): ResponseInterface
    {
        $factory = new HttpFactory();
        $request = new ServerRequest('POST', 'https://store.example/ucp/mcp', [
            'Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream',
            'MCP-Protocol-Version' => $version,
        ], $body);
        $transport = new StreamableHttpTransport(
            $request,
            responseFactory: $factory,
            streamFactory: $factory,
            middleware: $adapter ? [new LegacyMethodErrors($factory, $factory)] : [],
            maxBodyBytes: Transport::MAX_REQUEST_BYTES,
        );
        return Server::builder()->setServerInfo('sdk-regression', '1.0.0')->build()->run($transport);
    }
}
