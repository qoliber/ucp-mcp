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

class ToolError extends \RuntimeException
{
    /**
     * Carry a public JSON-RPC error.
     *
     * @param int $rpcCode
     * @param string $message
     * @param array<string,mixed> $data
     * @param int $httpStatus
     */
    public function __construct(
        public readonly int $rpcCode,
        string $message,
        public readonly array $data = [],
        public readonly int $httpStatus = 200,
    ) {
        parent::__construct($message, $rpcCode);
    }
}
