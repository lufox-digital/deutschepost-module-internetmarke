<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestCase\Webservice;

use DeutschePost\Internetmarke\Model\Webservice\ProductsServiceFactory;
use DeutschePost\Internetmarke\Model\Webservice\ProductsServiceFactoryInterface;
use DeutschePost\Sdk\InternetmarkeProducts\Api\ProductServiceInterface;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * The product list update loads from the Products API instead of ProdWS (DHLGW-1626).
 */
class ProductsServiceFactoryTest extends TestCase
{
    #[\PHPUnit\Framework\Attributes\Test]
    public function createsTheProductsApiService(): void
    {
        $factory = Bootstrap::getObjectManager()->get(ProductsServiceFactoryInterface::class);

        self::assertInstanceOf(ProductsServiceFactory::class, $factory);
        self::assertInstanceOf(ProductServiceInterface::class, $factory->createProductService());
    }
}
