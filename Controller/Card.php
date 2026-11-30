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
use Magento\Framework\App\Request\Http;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\Result\RawFactory;
use Qoliber\UcpMcp\Model\ServerCard;
use Qoliber\UcpMcp\Model\ServerCardSchema;
use Qoliber\UcpMcp\Model\Settings;

class Card implements HttpGetActionInterface, HttpHeadActionInterface
{
    /**
     * Initialize store-scoped card rendering.
     *
     * @param Http $request
     * @param RawFactory $resultFactory
     * @param Settings $settings
     * @param ServerCard $card
     */
    public function __construct(
        private readonly Http $request,
        private readonly RawFactory $resultFactory,
        private readonly Settings $settings,
        private readonly ServerCard $card,
    ) {
    }

    /**
     * Render the enabled store’s experimental or compatibility card.
     */
    public function execute(): Raw
    {
        $result = $this->resultFactory->create()
            ->setHeader('Cache-Control', 'no-store', true)
            ->setHeader('Access-Control-Allow-Origin', '*', true)
            ->setHeader('X-Content-Type-Options', 'nosniff', true);

        $endpoint = $this->settings->getEndpoint();
        if ($endpoint === null) {
            return $result->setHttpResponseCode(404)->setContents('');
        }

        $legacy = strtolower(rtrim($this->request->getPathInfo(), '/')) !== ServerCard::PATH;
        $type = $legacy ? 'application/json' : ServerCard::MEDIA_TYPE;

        return $result->setHeader('Content-Type', $type, true)
            ->setHeader('Link', '<' . $endpoint . '/server-card.schema.json>; rel="describedby"; type="'
                . ServerCardSchema::MEDIA_TYPE . '"', true)
            ->setContents(json_encode($this->card->getDocument($endpoint, $legacy), JSON_THROW_ON_ERROR));
    }
}
