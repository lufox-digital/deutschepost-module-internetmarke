<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestCase\ProductList;

use DeutschePost\Internetmarke\Model\ProductList\ProductFilter;
use DeutschePost\Internetmarke\Model\ProductList\ProductList;
use DeutschePost\Internetmarke\Model\ProductList\ProductListBuilder;
use DeutschePost\Internetmarke\Test\Integration\Provider\ProductVersionsProvider;
use DeutschePost\Sdk\InternetmarkeProducts\Api\Data\SalesProductInterface;
use DeutschePost\Sdk\InternetmarkeProducts\Model\SalesProduct;
use DeutschePost\Sdk\InternetmarkeProducts\Model\Value;
use DeutschePost\Sdk\InternetmarkeProducts\Model\ValueRange;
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
        $range = new ValueRange(0.0, 100.0, 'mm');

        return new SalesProduct(
            (string) $pplId,
            "Product $pplId",
            1,
            (string) $pplId,
            'national',
            new Value(1.0, 'EUR'),
            $range,
            $range,
            $range,
            new ValueRange(0.0, 1000.0, 'g'),
            new \DateTimeImmutable('2027-01-01'),
            null,
            61,
            61
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function offersGoodsShipmentAndRegisteredLettersWithReturnReceipt(): void
    {
        // PPL 61: Standardbrief, Kompaktbrief, Großbrief, Warensendung 1000 g, Warensendung 2000 g,
        // Großbrief + Einschreiben + Rückschein, Maxibrief + Einschreiben + Rückschein
        $pplIds = [1, 11, 21, 290, 331, 1028, 1038];
        $productList = new ProductList(
            61,
            new \DateTimeImmutable('2027-01-01'),
            null,
            array_map($this->createProduct(...), $pplIds)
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

    /**
     * Products API on 14.12.2026: 51 products in PPL 60 and 43 in PPL 61, of which the module offers 19 and 14.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function keepsTheSupportedProductsOfEachList(): void
    {
        $productLists = (new ProductListBuilder())->build(
            ProductVersionsProvider::getProductVersions(),
            new \DateTimeImmutable('2026-12-14 12:00:00', new \DateTimeZone('Europe/Berlin'))
        );

        $filtered = (new ProductFilter())->filter($productLists);

        self::assertSame(
            [
                [60, '2026-01-01T00:00:00+01:00', '2026-12-31T23:59:59+01:00', 19],
                [61, '2027-01-01T00:00:00+01:00', null, 14],
            ],
            array_map(
                static fn (ProductList $list) => [
                    $list->getId(),
                    $list->getValidFrom()->format(DATE_ATOM),
                    $list->getValidTo()?->format(DATE_ATOM),
                    count($list->getProducts()),
                ],
                $filtered
            )
        );
    }
}
