<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestDouble;

use DeutschePost\Internetmarke\Model\ProductList\ProductList;
use DeutschePost\Internetmarke\Model\ResourceModel\ProductList\SaveHandler;
use DeutschePost\Sdk\Internetmarke\Api\Data\ContractProductInterface;

/**
 * Records what would be written to the product list tables instead of writing it.
 */
class SaveHandlerSpy extends SaveHandler
{
    /**
     * @var array<int, array{0: ProductList[], 1: ContractProductInterface[]}>
     */
    public array $calls = [];

    #[\Override]
    public function save(array $productLists, array $contractProducts): void
    {
        $this->calls[] = [$productLists, $contractProducts];
    }
}
