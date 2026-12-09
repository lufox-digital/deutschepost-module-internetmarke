<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Model\ProductList;

use DeutschePost\Sdk\ProdWS\Api\Data\SalesProductInterface;
use DeutschePost\Sdk\ProdWS\Api\Data\SalesProductListInterface;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\SalesProductList;

/**
 * Filter shipping products.
 *
 * Only a subset of the shipping products available at the web service
 * are supported in the application. Remove the products that cannot be
 * used for shipping ecommerce goods anyway.
 */
class ProductFilter
{
    /**
     * List of PPL IDs to be used in the application.
     *
     * @var int[]
     */
    private $supportedProducts = [
        // national: large and maxi letter, goods shipment up to 1000 g and 2000 g
        21, 31, 290, 331,
        // national: registered mail (drop-off, signature, return receipt)
        1022, 1027, 1028, 1032, 1037, 1038,
        // international: medium and large letter, registered
        10051, 10071, 11056, 11076,
        // PPL 60 only (until 31.12.2026): maxi letter with surcharge, international maxi letter up to 2000 g
        41, 1042, 1047, 10091, 11096,
    ];

    /**
     * @param SalesProductListInterface[] $productLists
     * @return SalesProductListInterface[]
     */
    public function filter(array $productLists): array
    {
        return array_map(
            function (SalesProductListInterface $productList) {
                return new SalesProductList(
                    $productList->getId(),
                    $productList->getValidFrom(),
                    $productList->getValidTo(),
                    array_filter(
                        $productList->getProducts(),
                        function (SalesProductInterface $salesProduct) {
                            return in_array((int) $salesProduct->getPPLId(), $this->supportedProducts);
                        }
                    )
                );
            },
            $productLists
        );
    }
}
