<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Model\Webservice;

use DeutschePost\Sdk\InternetmarkeProducts\Api\ProductServiceInterface;

interface ProductsServiceFactoryInterface
{
    public function createProductService(): ProductServiceInterface;
}
