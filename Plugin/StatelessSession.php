<?php

/**
 * Qoliber Open Source Software
 *
 * @package   Qoliber_UcpMcp
 * @copyright Copyright (c) 2026 Qoliber (https://qoliber.com)
 * @license   MIT, see LICENSE.md
 */

declare(strict_types=1);

namespace Qoliber\UcpMcp\Plugin;

use Magento\Framework\App\Request\Http;
use Magento\Framework\Session\SessionStartChecker;
use Qoliber\UcpMcp\Controller\Router;

class StatelessSession
{
    /**
     * Inspect the current frontend route.
     *
     * @param Http $request
     */
    public function __construct(private readonly Http $request)
    {
    }

    /**
     * Suppress session startup on owned MCP routes.
     *
     * @param SessionStartChecker $subject
     * @param bool $result
     */
    public function afterCheck(SessionStartChecker $subject, bool $result): bool
    {
        return $result && !Router::owns($this->request->getPathInfo());
    }
}
