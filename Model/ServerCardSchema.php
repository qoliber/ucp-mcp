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

use Magento\Framework\Filesystem\Driver\File;

class ServerCardSchema
{
    public const PATH = ServerCard::PATH . '.schema.json';
    public const MEDIA_TYPE = 'application/schema+json';

    /**
     * @param File $files
     */
    public function __construct(private readonly File $files)
    {
    }

    /**
     * Return a validation schema while preserving empty JSON objects.
     *
     * @return \stdClass
     */
    public function getDocument(): \stdClass
    {
        $source = $this->files->fileGetContents(__DIR__ . '/../etc/schema/server-card.schema.json');
        // Preserve empty schema objects: {} is valid JSON Schema, whereas [] is not.
        $schema = json_decode($source, false, 64, JSON_THROW_ON_ERROR);
        if (!$schema instanceof \stdClass) {
            throw new \RuntimeException('The packaged MCP Server Card schema must be an object.');
        }
        // Upstream ships definitions only. Select the card so validation is not a no-op.
        $schema->{'$ref'} = '#/$defs/ServerCard';
        $schema->{'$comment'} = 'Qoliber modification: selects the upstream ServerCard definition with a root $ref.';
        return $schema;
    }
}
