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

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\UrlInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Qoliber\Ucp\Model\Config;

class Settings
{
    public const ENDPOINT = '/ucp/mcp';
    public const XML_PATH_ENABLED = 'qoliber_ucp/general/mcp_enabled';

    /**
     * Initialize store-scoped transport settings.
     *
     * @param StoreManagerInterface $stores
     * @param ScopeConfigInterface $config
     * @param Config $ucpConfig
     * @param Http $request
     */
    public function __construct(
        private readonly StoreManagerInterface $stores,
        private readonly ScopeConfigInterface $config,
        private readonly Config $ucpConfig,
        private readonly Http $request,
    ) {
    }

    /**
     * Return the canonical endpoint only for an enabled secure request.
     */
    public function getEndpoint(): ?string
    {
        if (!$this->request->isSecure()) {
            return null;
        }
        $store = $this->stores->getStore();
        $storeId = (int) $store->getId();
        if (!$this->ucpConfig->isEnabled($storeId)
            || !$this->config->isSetFlag(self::XML_PATH_ENABLED, ScopeInterface::SCOPE_STORE, $storeId)
        ) {
            return null;
        }

        $base = rtrim((string) $store->getBaseUrl(UrlInterface::URL_TYPE_LINK, true), '/');
        // phpcs:ignore Magento2.Functions.DiscouragedFunction -- Inspect only the configured canonical base URL.
        $parts = parse_url($base);
        if (!filter_var($base, FILTER_VALIDATE_URL) || !is_array($parts) || ($parts['scheme'] ?? '') !== 'https'
            || isset($parts['user']) || isset($parts['fragment']) || isset($parts['query'])
        ) {
            return null;
        }

        return $base . self::ENDPOINT;
    }
}
