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

use Magento\Framework\App\ActionFactory;
use Magento\Framework\App\ActionInterface;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\RouterInterface;
use Qoliber\UcpMcp\Model\ServerCard;
use Qoliber\UcpMcp\Model\ServerCardSchema;
use Qoliber\UcpMcp\Model\Settings;

class Router implements RouterInterface
{
    private const LEGACY_CARD = '/.well-known/mcp/server-card.json';

    private const ACTIONS = [
        Settings::ENDPOINT => Endpoint::class,
        ServerCard::PATH => Card::class,
        ServerCardSchema::PATH => Schema::class,
        self::LEGACY_CARD => Card::class,
    ];

    /**
     * Initialize routing for the optional MCP transport.
     *
     * @param ActionFactory $actions
     * @param Settings $settings
     */
    public function __construct(
        private readonly ActionFactory $actions,
        private readonly Settings $settings,
    ) {
    }

    /**
     * Resolve canonical MCP paths and their case or trailing-slash aliases.
     *
     * @param RequestInterface $request
     */
    public function match(RequestInterface $request): ?ActionInterface
    {
        if (!$request instanceof Http) {
            return null;
        }

        $path = strtolower(rtrim($request->getPathInfo(), '/'));
        $action = self::ACTIONS[$path] ?? null;
        if ($path === self::LEGACY_CARD && $this->settings->getEndpoint() === null) {
            return null;
        }
        return $action !== null ? $this->actions->create($action) : null;
    }

    /**
     * Identify paths that must never start a PHP session.
     *
     * @param string $path
     */
    // phpcs:ignore Magento2.Functions.StaticFunction -- Pure route ownership predicate shared with session protection.
    public static function owns(string $path): bool
    {
        return isset(self::ACTIONS[strtolower(rtrim($path, '/'))]);
    }
}
