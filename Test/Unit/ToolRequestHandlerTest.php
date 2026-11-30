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

use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use Mcp\Server\Session\SessionInterface;
use PHPUnit\Framework\TestCase;
use Qoliber\UcpMcp\Model\CatalogTools;
use Qoliber\UcpMcp\Model\ToolRequestHandler;
use Qoliber\UcpMcp\Model\ToolError;

class ToolRequestHandlerTest extends TestCase
{
    public function testDiscoveryHttpStatusDoesNotLeakIntoASubsequentSuccessfulCall(): void
    {
        $calls = 0;
        $tools = $this->createMock(CatalogTools::class);
        $tools->method('call')->willReturnCallback(static function () use (&$calls): array {
            if ($calls++ === 0) {
                throw new ToolError(-32001, 'UCP discovery failed.', ['code' => 'profile_unreachable'], 424);
            }
            return ['ucp' => ['version' => '2026-08-25']];
        });
        $handler = new ToolRequestHandler($tools, new SchemaValidator(), 1);
        $request = (new CallToolRequest('lookup_catalog', [
            'meta' => (object) ['ucp-agent' => (object) ['profile' => 'https://agent.example/.well-known/ucp']],
            'catalog' => (object) ['ids' => ['sku']],
        ]))->withId('discovery');
        $session = $this->createMock(SessionInterface::class);
        self::assertInstanceOf(Error::class, $handler->handle($request, $session));
        self::assertSame(424, $handler->getHttpStatus());
        self::assertInstanceOf(Response::class, $handler->handle($request, $session));
        self::assertSame(200, $handler->getHttpStatus());
    }

    public function testBatchLimitRetainsTheProtocolErrorAndExplainsTheLocation(): void
    {
        $response = $this->invoke(['ids' => array_fill(0, 51, 'sku')]);
        self::assertInstanceOf(Error::class, $response);
        self::assertSame(-32602, $response->code);
        self::assertSame('request_too_large', $response->data['code']);
        self::assertSame('Lookup accepts at most 50 identifiers.', $response->data['content']);
        self::assertSame('/catalog/ids', $response->data['errors'][0]['pointer']);
    }

    public function testOtherInputErrorsAreActionableToolResults(): void
    {
        $response = $this->invoke(['ids' => 'sku']);
        self::assertInstanceOf(Response::class, $response);
        self::assertTrue($response->result->isError);
        self::assertFalse($response->result->hasStructuredContent());
        $feedback = json_decode($response->result->content[0]->text, true, 64, JSON_THROW_ON_ERROR);
        self::assertSame('invalid_request', $feedback['code']);
        self::assertSame('/catalog/ids', $feedback['errors'][0]['pointer']);
        self::assertSame('type', $feedback['errors'][0]['keyword']);
    }

    /**
     * @param array<string,mixed> $catalog
     * @return Response|Error
     */
    private function invoke(array $catalog): Response|Error
    {
        $tools = $this->createMock(CatalogTools::class);
        $tools->expects(self::never())->method('call');
        $handler = new ToolRequestHandler($tools, new SchemaValidator(), 1);
        $request = (new CallToolRequest('lookup_catalog', [
            'meta' => (object) ['ucp-agent' => (object) ['profile' => 'https://agent.example/.well-known/ucp']],
            'catalog' => (object) $catalog,
        ]))->withId('validation');
        $response = $handler->handle($request, $this->createMock(SessionInterface::class));
        self::assertSame($response instanceof Error ? 400 : 200, $handler->getHttpStatus());
        return $response;
    }
}
