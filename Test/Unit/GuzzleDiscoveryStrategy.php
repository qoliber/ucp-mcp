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
use Http\Discovery\Strategy\DiscoveryStrategy;

class GuzzleDiscoveryStrategy implements DiscoveryStrategy
{
    /** @param string $type
     * @return list<array{class: class-string<HttpFactory>}>
     */
    public static function getCandidates($type): array
    {
        return is_a(HttpFactory::class, $type, true) ? [['class' => HttpFactory::class]] : [];
    }
}
