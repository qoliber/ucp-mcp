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

use Mcp\Schema\Content\TextContent;
use Mcp\Schema\JsonRpc\Error;
use Mcp\Schema\JsonRpc\Request;
use Mcp\Schema\JsonRpc\Response;
use Mcp\Schema\Request\CallToolRequest;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\Capability\Discovery\SchemaValidator;
use Mcp\Server\Handler\Request\RequestHandlerInterface;
use Mcp\Server\Session\SessionInterface;

/** @implements RequestHandlerInterface<CallToolResult> */
class ToolRequestHandler implements RequestHandlerInterface
{
    /** @var int HTTP status for the single request handled by this transport instance. */
    private int $httpStatus = 200;

    /**
     * Preserve the UCP HTTP error mapping without reparsing serialized catalog responses.
     *
     * @return int
     */
    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * Initialize catalog execution and schema validation.
     *
     * @param CatalogTools $tools
     * @param SchemaValidator $validator
     * @param int $storeId
     */
    public function __construct(
        private readonly CatalogTools $tools,
        private readonly SchemaValidator $validator,
        private readonly int $storeId,
    ) {
    }

    /**
     * Handle catalog tool calls through the UCP binding.
     *
     * @param Request $request
     */
    public function supports(Request $request): bool
    {
        return $request instanceof CallToolRequest;
    }

    /**
     * Validate inputs and distinguish transport failures from tool feedback.
     *
     * @param Request $request
     * @param SessionInterface $session
     */
    public function handle(Request $request, SessionInterface $session): Response|Error
    {
        $this->httpStatus = 200;
        if (!$request instanceof CallToolRequest) {
            return Error::forInvalidParams('Expected a catalog tool call.', $request->getId());
        }
        $id = $request->getId();
        $definition = CatalogTools::definitions()[$request->name] ?? null;
        if ($definition === null) {
            return Error::forInvalidParams('Unknown catalog tool.', $id);
        }

        $errors = $this->validator->validateAgainstJsonSchema((object) $request->arguments, $definition['inputSchema']);
        if ($errors !== []) {
            $batch = false;
            foreach ($errors as $error) {
                $batch = $batch || ($error['pointer'] === '/catalog/ids' && $error['keyword'] === 'maxItems')
                    || ($error['pointer'] === '/catalog/pagination/limit' && $error['keyword'] === 'maximum');
            }
            $message = $request->name === 'lookup_catalog' && $batch
                ? 'Lookup accepts at most 50 identifiers.'
                : 'Catalog tool arguments do not match its input schema.';
            $data = ['code' => $batch ? 'request_too_large' : 'invalid_request',
                'content' => $message, 'errors' => $errors];
            $this->httpStatus = $batch ? 400 : 200;
            return $batch ? new Error($id, -32602, $message, $data) : $this->validationError($id, $data);
        }

        try {
            $catalog = $this->tools->call(
                $request->name,
                $request->arguments['meta'],
                $request->arguments['catalog'],
                $this->storeId,
            );
        } catch (ToolError $error) {
            if ($error->rpcCode === -32602 && ($error->data['code'] ?? '') !== 'request_too_large') {
                return $this->validationError($id, $error->data + ['content' => $error->getMessage()]);
            }
            $this->httpStatus = $error->httpStatus;
            return new Error($id, $error->rpcCode, $error->getMessage(), $error->data);
        }

        return new Response($id, new CallToolResult(
            [new TextContent(json_encode($catalog, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE))],
            structuredContent: $catalog,
        ));
    }

    /**
     * Supply actionable input feedback to the model without a protocol failure.
     *
     * @param string|int $id
     * @param array<string,mixed> $data
     * @return Response<CallToolResult>
     */
    private function validationError(string|int $id, array $data): Response
    {
        return new Response($id, new CallToolResult(
            [new TextContent(json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE))],
            isError: true,
        ));
    }
}
