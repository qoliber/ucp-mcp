<?php

/**
 * Qoliber Open Source Software
 *
 * @package   Qoliber_UcpMcp
 * @copyright Copyright (c) 2026 Qoliber (https://qoliber.com)
 * @license   MIT, see LICENSE.md
 */

declare(strict_types=1);

namespace Qoliber\UcpMcp\Controller;

use Magento\Framework\App\Action\HttpDeleteActionInterface;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpOptionsActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\CsrfAwareActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Request\InvalidRequestException;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Qoliber\UcpMcp\Model\Settings;
use Qoliber\UcpMcp\Model\Transport;

class Endpoint implements
    HttpGetActionInterface,
    HttpPostActionInterface,
    HttpDeleteActionInterface,
    HttpOptionsActionInterface,
    CsrfAwareActionInterface
{
    /**
     * Initialize the anonymous MCP endpoint.
     *
     * @param Http $request
     * @param RawFactory $results
     * @param Settings $settings
     * @param StoreManagerInterface $stores
     * @param Transport $transport
     * @param LoggerInterface $logger
     */
    public function __construct(
        private readonly Http $request,
        private readonly RawFactory $results,
        private readonly Settings $settings,
        private readonly StoreManagerInterface $stores,
        private readonly Transport $transport,
        private readonly LoggerInterface $logger,
    ) {
    }

    /**
     * Validate transport headers and render the SDK response.
     */
    public function execute(): Raw
    {
        $result = $this->results->create()
            ->setHeader('Cache-Control', 'no-store', true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true);

        $endpoint = $this->settings->getEndpoint();
        if ($endpoint === null || !$this->request->isSecure()) {
            return $result->setHttpResponseCode(404)->setContents('');
        }

        try {
            $length = $this->request->getHeader('Content-Length');
            $contentType = $this->request->getHeader('Content-Type');
        } catch (\Laminas\Http\Exception\InvalidArgumentException) {
            return $this->error($result, 400, -32600, 'Invalid HTTP request headers.');
        }
        if ((int) $length > Transport::MAX_REQUEST_BYTES) {
            return $this->error($result, 413, -32600, 'Request exceeds the MCP body limit.');
        }
        if ($this->request->isPost()) {
            $type = trim(explode(';', (string) $contentType, 2)[0]);
            if (strcasecmp($type, 'application/json') !== 0) {
                return $this->error($result, 415, -32600, 'Use application/json for MCP requests.');
            }
        }

        try {
            $response = $this->transport->run($this->request, $endpoint, (int) $this->stores->getStore()->getId());
            $contents = $response->getBody()->getContents();
        } catch (\Throwable $error) {
            $this->logger->error('Qoliber UCP MCP transport failed.', ['exception' => $error]);
            return $this->error($result, 500, -32603, 'Catalog request could not be completed.');
        }

        foreach ($response->getHeaders() as $name => $values) {
            if (!in_array(strtolower($name), ['cache-control', 'content-length', 'transfer-encoding'], true)) {
                $result->setHeader($name, implode(', ', $values), true);
            }
        }
        if ($response->getStatusCode() === 405) {
            $result->setHeader('Allow', 'POST, OPTIONS', true);
        }

        return $result->setHttpResponseCode($response->getStatusCode())->setContents($contents);
    }

    /**
     * Exempt read-only public tool calls from form-key validation.
     *
     * @param RequestInterface $request
     */
    public function createCsrfValidationException(RequestInterface $request): ?InvalidRequestException
    {
        return null;
    }

    /**
     * Delegate cross-origin protection to the MCP transport.
     *
     * @param RequestInterface $request
     */
    public function validateForCsrf(RequestInterface $request): ?bool
    {
        // The transport applies its Origin policy and all tools read the guest catalog.
        return true;
    }

    /**
     * Render a sanitized JSON-RPC transport error.
     *
     * @param Raw $result
     * @param int $status
     * @param int $code
     * @param string $message
     */
    private function error(Raw $result, int $status, int $code, string $message): Raw
    {
        return $result->setHttpResponseCode($status)
            ->setHeader('Content-Type', 'application/json', true)
            ->setContents(json_encode([
                'jsonrpc' => '2.0',
                'id' => null,
                'error' => ['code' => $code, 'message' => $message],
            ], JSON_THROW_ON_ERROR));
    }
}
