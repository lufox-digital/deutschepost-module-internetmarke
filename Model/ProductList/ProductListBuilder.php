<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Model\ProductList;

use DeutschePost\Sdk\InternetmarkeProducts\Api\Data\SalesProductInterface;

/**
 * Build PPL product lists from sales product versions.
 *
 * The Products API delivers product versions, not lists. A product version belongs to every
 * PPL list from its PPL version min to max. A list is valid from the latest start of its
 * products until one second before the next list (by list ID) starts; the last list is open-ended.
 * Lists that ended before the given point in time, or that end before they start, are left out.
 */
class ProductListBuilder
{
    /**
     * @param SalesProductInterface[] $products
     * @return ProductList[] ordered by list ID
     */
    public function build(array $products, \DateTimeInterface $now): array
    {
        $productsByList = [];
        foreach ($products as $product) {
            for ($listId = $product->getPplVersionMin(); $listId <= $product->getPplVersionMax(); $listId++) {
                $productsByList[$listId][] = $product;
            }
        }

        ksort($productsByList);

        $validFromByList = array_map(
            static fn (array $listProducts): \DateTimeImmutable => max(array_map(
                static fn (SalesProductInterface $product): \DateTimeImmutable => $product->getValidFrom(),
                $listProducts
            )),
            $productsByList
        );

        $productLists = [];
        $listIds = array_keys($productsByList);
        foreach ($listIds as $index => $listId) {
            $nextListId = $listIds[$index + 1] ?? null;
            $validFrom = $validFromByList[$listId];
            $validTo = $nextListId === null ? null : $validFromByList[$nextListId]->modify('-1 second');

            if ($validTo !== null && ($validTo < $now || $validTo < $validFrom)) {
                continue;
            }

            $productLists[] = new ProductList($listId, $validFrom, $validTo, $productsByList[$listId]);
        }

        return $productLists;
    }
}
