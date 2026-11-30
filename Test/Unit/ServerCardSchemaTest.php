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

use Magento\Framework\Filesystem\Driver\File;
use PHPUnit\Framework\TestCase;
use Qoliber\UcpMcp\Controller\Router;
use Qoliber\UcpMcp\Model\ServerCardSchema;

class ServerCardSchemaTest extends TestCase
{
    public function testPackagedSchemaSelectsTheRequiredCardDefinition(): void
    {
        $schema = (new ServerCardSchema(new File()))->getDocument();
        self::assertSame('#/$defs/ServerCard', $schema->{'$ref'});
        self::assertContains('name', $schema->{'$defs'}->ServerCard->required);
        self::assertContains('version', $schema->{'$defs'}->ServerCard->required);
        self::assertInstanceOf(\stdClass::class, $schema->{'$defs'}->MetaObject->additionalProperties);
        self::assertTrue(Router::owns(ServerCardSchema::PATH));
    }
}
