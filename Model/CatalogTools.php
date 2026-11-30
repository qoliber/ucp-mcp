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

use Psr\Log\LoggerInterface;
use Qoliber\Ucp\Model\Catalog;
use Qoliber\Ucp\Model\Config;
use Qoliber\Ucp\Model\InputValidator;
use Qoliber\Ucp\Model\Protocol;
use Qoliber\Ucp\Model\ProtocolException;
use Qoliber\Ucp\Model\RequestValidationException;

/** Execute UCP catalog operations without depending on the MCP HTTP or SDK bindings. */
class CatalogTools
{
    /**
     * Initialize the shared UCP catalog services.
     *
     * @param Config $config
     * @param Catalog $catalog
     * @param InputValidator $validator
     * @param Protocol $protocol
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Config $config,
        private readonly Catalog $catalog,
        private readonly InputValidator $validator,
        private readonly Protocol $protocol,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Describe the public tools independently of any transport or store.
     *
     * @return array<string,array{operation:string,description:string,inputSchema:array<string,mixed>}>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Static catalog schema has no dependencies.
    public static function definitions(): array
    {
        $identifier = ['type' => 'string', 'minLength' => 1, 'maxLength' => 256];
        $amount = ['type' => 'integer', 'minimum' => 0];
        $common = [
            'context' => ['type' => 'object', 'properties' => ['currency' => ['type' => 'string']]],
            'signals' => ['type' => 'object'],
            'filters' => [
                'type' => 'object',
                'properties' => [
                    'categories' => [
                        'type' => 'array',
                        'items' => $identifier,
                        'minItems' => 1,
                        'maxItems' => 20,
                        'description' => 'Magento category IDs as strings.',
                    ],
                    'price' => [
                        'type' => 'object',
                        'properties' => ['min' => $amount, 'max' => $amount],
                        'description' => 'Price bounds in the store currency’s minor units.',
                    ],
                ],
            ],
        ];

        return [
            'search_catalog' => [
                'operation' => 'search',
                'description' => 'Search the public catalog by product name or SKU, category, or price.',
                'inputSchema' => self::schema($common + [
                    'query' => ['type' => 'string', 'maxLength' => 500],
                    'attribution' => ['type' => 'object'],
                    'pagination' => [
                        'type' => 'object',
                        'properties' => [
                            'limit' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 50],
                            'cursor' => ['type' => 'string'],
                        ],
                    ],
                ]),
            ],
            'lookup_catalog' => [
                'operation' => 'lookup',
                'description' => 'Look up public products or variants by identifier or SKU.',
                'inputSchema' => self::schema($common + [
                    'ids' => ['type' => 'array', 'items' => $identifier, 'minItems' => 1, 'maxItems' => 50],
                ], ['ids']),
            ],
            'get_product' => [
                'operation' => 'product',
                'description' => 'Get full public product detail, with optional variant option selections.',
                'inputSchema' => self::schema($common + [
                    'id' => $identifier,
                    'preferences' => ['type' => 'array', 'items' => $identifier, 'maxItems' => 10],
                    'selected' => [
                        'type' => 'array',
                        'maxItems' => 10,
                        'items' => [
                            'type' => 'object',
                            'properties' => [
                                'name' => ['type' => 'string', 'maxLength' => 128],
                                'label' => ['type' => 'string', 'maxLength' => 256],
                            ],
                            'required' => ['name', 'label'],
                        ],
                    ],
                ], ['id']),
            ],
        ];
    }

    /**
     * Negotiate and execute an anonymous catalog read for one store view.
     *
     * @param string $name
     * @param mixed $meta Original JSON-RPC metadata value.
     * @param mixed $catalog Original JSON-RPC catalog value.
     * @param int $storeId
     * @return array<string,mixed>
     */
    public function call(string $name, mixed $meta, mixed $catalog, int $storeId): array
    {
        $operation = self::definitions()[$name]['operation'] ?? null;
        if ($operation === null) {
            throw new ToolError(-32602, 'Unknown catalog tool.');
        }
        if (!$this->config->isEnabled($storeId)) {
            throw new ToolError(-32000, 'UCP catalog is disabled.', ['code' => 'disabled'], 404);
        }
        if (!$catalog instanceof \stdClass) {
            throw new ToolError(-32602, 'Catalog arguments must be a JSON object.', ['code' => 'invalid_request']);
        }

        $capability = $operation === 'search' ? Protocol::SEARCH : Protocol::LOOKUP;
        $agent = $meta instanceof \stdClass ? ($meta->{'ucp-agent'} ?? null) : null;
        $profile = $agent instanceof \stdClass ? ($agent->profile ?? null) : null;

        try {
            $this->protocol->negotiateProfile(
                is_string($profile) ? $profile : '',
                $this->config->profiles($storeId),
                $capability,
            );
            // Retain object and list types through the existing REST request validator.
            $json = json_encode(
                $catalog,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION,
                32,
            );
            return $this->catalog->execute($operation, $this->validator->decode($json), $storeId);
        } catch (ProtocolException $error) {
            if ($error->httpStatus === 200) {
                return $this->businessError($error, $capability);
            }
            $data = ['code' => $error->protocolCode, 'content' => $error->getMessage()];
            if ($error->protocolCode === 'request_too_large') {
                throw new ToolError(-32602, $error->getMessage(), $data, $error->httpStatus);
            }
            throw new ToolError(-32001, 'UCP discovery failed.', $data, $error->httpStatus);
        } catch (RequestValidationException $error) {
            throw new ToolError(-32602, $error->getMessage(), ['code' => 'invalid_request']);
        } catch (\JsonException) {
            throw new ToolError(-32602, 'Invalid catalog arguments.', ['code' => 'invalid_request']);
        } catch (\Throwable $error) {
            $this->logger->error('UCP public catalog tool failed.', ['exception' => $error]);
            throw new ToolError(-32603, 'Catalog request could not be completed.', ['code' => 'internal_error'], 500);
        }
    }

    /**
     * Wrap tool arguments in the UCP metadata and catalog objects.
     *
     * @param array<string,mixed> $properties
     * @param list<string> $required
     * @return array<string,mixed>
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Builds a plain JSON Schema object.
    private static function schema(array $properties, array $required = []): array
    {
        $catalog = ['type' => 'object', 'properties' => $properties];
        if ($required !== []) {
            $catalog['required'] = $required;
        }

        return [
            'type' => 'object',
            'properties' => [
                'meta' => [
                    'type' => 'object',
                    'properties' => [
                        'ucp-agent' => [
                            'type' => 'object',
                            'properties' => [
                                'profile' => [
                                    'type' => 'string',
                                    'format' => 'uri',
                                    'maxLength' => 2048,
                                    'description' => 'The HTTPS URI of an onboarded UCP platform profile.',
                                ],
                            ],
                            'required' => ['profile'],
                        ],
                    ],
                    'required' => ['ucp-agent'],
                ],
                'catalog' => $catalog,
            ],
            'required' => ['meta', 'catalog'],
        ];
    }

    /**
     * Package business errors as UCP results.
     *
     * @param ProtocolException $error
     * @param string $capability
     * @return array<string,mixed>
     */
    private function businessError(ProtocolException $error, string $capability): array
    {
        $metadata = $this->protocol->metadata($capability, false);
        if ($error->protocolCode === 'capabilities_incompatible') {
            $metadata['capabilities'] = new \stdClass();
        }

        return [
            'ucp' => $metadata,
            'messages' => [[
                'type' => 'error',
                'code' => $error->protocolCode,
                'content' => $error->getMessage(),
                'severity' => 'unrecoverable',
            ]],
        ];
    }
}
