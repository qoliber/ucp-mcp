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

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpHeadActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Qoliber\UcpMcp\Model\ServerCardSchema;
use Qoliber\UcpMcp\Model\Settings;

class Schema implements HttpGetActionInterface, HttpHeadActionInterface
{
    /**
     * @param RawFactory $resultFactory
     * @param Settings $settings
     * @param ServerCardSchema $schema
     */
    public function __construct(
        private readonly RawFactory $resultFactory,
        private readonly Settings $settings,
        private readonly ServerCardSchema $schema,
    ) {
    }

    /**
     * Serve the packaged schema for an enabled HTTPS store.
     *
     * @return Raw
     */
    public function execute(): Raw
    {
        $result = $this->resultFactory->create()
            ->setHeader('Cache-Control', 'no-store', true)
            ->setHeader('Access-Control-Allow-Origin', '*', true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true);

        if ($this->settings->getEndpoint() === null) {
            return $result->setHttpResponseCode(404)->setContents('');
        }

        return $result->setHeader('Content-Type', ServerCardSchema::MEDIA_TYPE, true)
            ->setContents(json_encode($this->schema->getDocument(), JSON_THROW_ON_ERROR));
    }
}
