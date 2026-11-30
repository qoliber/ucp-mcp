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

use GuzzleHttp\Psr7\Utils;
use Mcp\Schema\Enum\ProtocolVersion;
use Mcp\Schema\Exception\InvalidInputMessageException;
use Mcp\Schema\Exception\UnknownMethodException;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\MessageFactory;
use Mcp\Server\Wire\InboundClassifier;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/** Correct the SDK 0.10 handshake dispatcher mapping unknown methods to Invalid Request. */
class LegacyMethodErrors implements MiddlewareInterface
{
    /**
     * Initialize response factories for the SDK compatibility adapter.
     *
     * @param ResponseFactoryInterface $responses
     * @param StreamFactoryInterface $streams
     */
    public function __construct(
        private readonly ResponseFactoryInterface $responses,
        private readonly StreamFactoryInterface $streams,
    ) {
    }

    /**
     * Correct only valid unknown legacy methods and notifications.
     *
     * @param ServerRequestInterface $request
     * @param RequestHandlerInterface $handler
     */
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $revision = $request->getHeaderLine('MCP-Protocol-Version');
        $version = $revision === '' ? ProtocolVersion::DEFAULT_HEADER_VERSION : ProtocolVersion::tryFrom($revision);
        $stream = $request->getBody();
        if ($request->getMethod() !== 'POST' || $version === null || $version->isModern() || !$stream->isSeekable()) {
            return $handler->handle($request);
        }

        $position = $stream->tell();
        $body = Utils::copyToString($stream, Transport::MAX_REQUEST_BYTES + 1);
        $stream->seek($position);
        if (strlen($body) > Transport::MAX_REQUEST_BYTES) {
            return $handler->handle($request);
        }
        $era = (new InboundClassifier())->classify(
            'POST',
            $body,
            $revision === '' ? [] : ['MCP-Protocol-Version' => $revision],
        );
        if ($era->modern || $era->isRejected()) {
            return $handler->handle($request);
        }
        try {
            $frame = json_decode($body, false, 512, JSON_THROW_ON_ERROR);
            if (!$frame instanceof \stdClass || ($frame->jsonrpc ?? null) !== '2.0'
                || !is_string($frame->method ?? null)
                || property_exists($frame, 'result') || property_exists($frame, 'error')
                || (property_exists($frame, 'params')
                    && !$frame->params instanceof \stdClass && !is_array($frame->params))
                || (property_exists($frame, 'id') && !is_string($frame->id) && !is_int($frame->id))
            ) {
                return $handler->handle($request);
            }
            MessageFactory::make()->create($body);
        } catch (UnknownMethodException $error) {
            if (!property_exists($frame, 'id')) {
                return $this->responses->createResponse(202);
            }
            return $this->responses->createResponse(200)->withHeader('Content-Type', 'application/json')
                ->withBody($this->streams->createStream(json_encode(
                    Error::forMethodNotFound($error->getMessage(), $frame->id),
                    JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE,
                )));
        } catch (\JsonException | InvalidInputMessageException) {
            // Keep all other parsing, validation, and version failures under SDK ownership.
            return $handler->handle($request);
        }
        return $handler->handle($request);
    }
}
