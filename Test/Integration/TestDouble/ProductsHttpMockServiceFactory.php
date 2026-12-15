<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestDouble;

use DeutschePost\Internetmarke\Model\Webservice\ProductsServiceFactoryInterface;
use DeutschePost\Sdk\InternetmarkeProducts\Api\ProductServiceInterface;
use DeutschePost\Sdk\InternetmarkeProducts\Service\ServiceFactory;
use Psr\Log\NullLogger;

/**
 * Products API service factory with the real SDK, only the HTTP transport is replaced.
 */
class ProductsHttpMockServiceFactory implements ProductsServiceFactoryInterface
{
    private ServiceFactory $sdkFactory;

    public function __construct(QueueHttpClient $httpClient)
    {
        $this->sdkFactory = new ServiceFactory('test-api-key', new NullLogger(), $httpClient);
    }

    public function createProductService(): ProductServiceInterface
    {
        return $this->sdkFactory->createProductService();
    }
}
