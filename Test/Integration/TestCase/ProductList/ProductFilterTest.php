<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestCase\ProductList;

use DeutschePost\Internetmarke\Model\ProductList\ProductFilter;
use DeutschePost\Sdk\ProdWS\Api\Data\SalesProductInterface;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\BasicProduct;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\SalesProduct;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\SalesProductComponents;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\SalesProductList;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\Value;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\ValueRange;
use PHPUnit\Framework\TestCase;

/**
 * The module offers the letter products Deutsche Post rated relevant for shipping goods (DHLGW-1040):
 * large and maxi letters with their registered mail variants and goods shipments. Small formats
 * (standard and compact letter, postcard) are left out (DHLGW-1625).
 */
class ProductFilterTest extends TestCase
{
    private function createProduct(int $pplId): SalesProduct
    {
        $price = new Value('EUR', 1.0);
        $range = new ValueRange('mm', 0.0, 100.0);
        $basicProduct = new BasicProduct(
            (string) $pplId,
            "Product $pplId",
            1,
            'national',
            $price,
            $range,
            $range,
            $range,
            $range,
            new \DateTime('2027-01-01'),
            null
        );

        return new SalesProduct(
            (string) $pplId,
            "Product $pplId",
            1,
            (string) $pplId,
            'national',
            $price,
            $range,
            $range,
            $range,
            $range,
            new SalesProductComponents($basicProduct, [])
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function offersGoodsShipmentAndRegisteredLettersWithReturnReceipt(): void
    {
        // PPL 61: Standardbrief, Kompaktbrief, Großbrief, Warensendung 1000 g, Warensendung 2000 g,
        // Großbrief + Einschreiben + Rückschein, Maxibrief + Einschreiben + Rückschein
        $pplIds = [1, 11, 21, 290, 331, 1028, 1038];
        $productList = new SalesProductList(
            61,
            new \DateTime('2027-01-01'),
            null,
            array_map(fn (int $pplId) => $this->createProduct($pplId), $pplIds)
        );

        $filtered = (new ProductFilter())->filter([$productList]);

        self::assertSame(
            [21, 290, 331, 1028, 1038],
            array_values(array_map(
                fn (SalesProductInterface $product) => (int) $product->getPPLId(),
                $filtered[0]->getProducts()
            ))
        );
    }
}
