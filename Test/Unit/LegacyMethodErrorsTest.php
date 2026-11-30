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
use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Qoliber\UcpMcp\Model\LegacyMethodErrors;

class LegacyMethodErrorsTest extends TestCase
{
    /** @dataProvider frames */
    #[\PHPUnit\Framework\Attributes\DataProvider('frames')]
    public function testOnlyUnknownLegacyMethodsAreTranslated(
        string $body,
        string $revision,
        int $status,
        ?int $code,
    ): void {
        $factory = new HttpFactory();
        $request = new ServerRequest(
            'POST',
            'https://store.example/ucp/mcp',
            ['MCP-Protocol-Version' => $revision],
            $body,
        );
        $handler = new class implements RequestHandlerInterface {
            /** @var string|null */
            public ?string $body = null;

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                $this->body = (string) $request->getBody();
                return new Response(418);
            }
        };
        $response = (new LegacyMethodErrors($factory, $factory))->process($request, $handler);
        self::assertSame($status, $response->getStatusCode());
        if ($code !== null) {
            $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame($code, $payload['error']['code']);
            self::assertSame('qa', $payload['id']);
        } elseif ($status === 418) {
            self::assertSame($body, $handler->body, 'The SDK still receives the complete, rewound body.');
        } else {
            self::assertSame('', (string) $response->getBody());
        }
    }

    /** @return list<array{string, string, int, ?int}> */
    public static function frames(): array
    {
        $unknown = '{"jsonrpc":"2.0","id":"qa","method":"unknown/method"}';
        return [
            [$unknown, '2025-11-25', 200, -32601],
            [$unknown, '', 200, -32601],
            ['{"jsonrpc":"2.0","method":"unknown/notification"}', '2025-11-25', 202, null],
            ['{"jsonrpc":"2.0","id":"qa","method":"unknown/method","params":[1]}', '2025-11-25', 200, -32601],
            ['{"jsonrpc":"2.0","id":"qa","method":"tools/list"}', '2025-11-25', 418, null],
            [str_replace('2.0', '1.0', $unknown), '2025-11-25', 418, null],
            ['{"jsonrpc":"2.0","id":null,"method":"unknown/method"}', '2025-11-25', 418, null],
            ['{', '2025-11-25', 418, null],
            ['[]', '2025-11-25', 418, null],
            [$unknown, '1900-01-01', 418, null],
            [$unknown, '2026-07-28', 418, null],
            [json_encode(
                ['jsonrpc' => '2.0', 'id' => 'qa', 'method' => 'unknown/method',
                'params' => ['_meta' => ['io.modelcontextprotocol/protocolVersion' => '2026-07-28']]],
                JSON_THROW_ON_ERROR
            ), '2025-11-25', 418, null],
            [str_repeat(' ', 81921), '2025-11-25', 418, null],
        ];
    }
}
