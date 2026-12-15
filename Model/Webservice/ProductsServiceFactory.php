<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Model\Webservice;

use DeutschePost\Sdk\InternetmarkeProducts\Api\ProductServiceInterface;
use DeutschePost\Sdk\InternetmarkeProducts\Service\ServiceFactory;
use Psr\Log\LoggerInterface;

/**
 * Products API (Post & Parcel Germany), authorized with the module's Internetmarke client ID as API key.
 */
class ProductsServiceFactory implements ProductsServiceFactoryInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
    ) {
    }

    #[\Override]
    public function createProductService(): ProductServiceInterface
    {
        return (new ServiceFactory(InternetmarkeServiceFactory::API_CLIENT_ID, $this->logger))->createProductService();
    }
}
