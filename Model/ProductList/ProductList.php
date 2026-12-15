<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Model\ProductList;

use DeutschePost\Sdk\InternetmarkeProducts\Api\Data\SalesProductInterface;

/**
 * A PPL product list (Produktpreisliste) with the sales product versions valid in it.
 */
class ProductList
{
    /**
     * @param SalesProductInterface[] $products
     */
    public function __construct(
        private readonly int $id,
        private readonly \DateTimeImmutable $validFrom,
        private readonly ?\DateTimeImmutable $validTo,
        private readonly array $products
    ) {
    }

    public function getId(): int
    {
        return $this->id;
    }

    public function getValidFrom(): \DateTimeImmutable
    {
        return $this->validFrom;
    }

    public function getValidTo(): ?\DateTimeImmutable
    {
        return $this->validTo;
    }

    /**
     * @return SalesProductInterface[]
     */
    public function getProducts(): array
    {
        return $this->products;
    }
}
