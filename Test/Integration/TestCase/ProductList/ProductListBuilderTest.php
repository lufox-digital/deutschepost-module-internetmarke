<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestCase\ProductList;

use DeutschePost\Internetmarke\Model\ProductList\ProductList;
use DeutschePost\Internetmarke\Model\ProductList\ProductListBuilder;
use DeutschePost\Internetmarke\Test\Integration\Provider\ProductVersionsProvider;
use PHPUnit\Framework\TestCase;

/**
 * The Products API knows no product lists, only product versions with a PPL version range (DHLGW-1626).
 *
 * A product version belongs to every PPL list within its range. A list is valid from the latest start
 * of its products until one second before the next list starts. On 14.12.2026 the API delivers the lists
 * 57 to 61; ProdWS delivered only the lists still valid, 60 with 51 and 61 with 43 products.
 */
class ProductListBuilderTest extends TestCase
{
    private const BERLIN = 'Europe/Berlin';

    /**
     * @return ProductList[]
     */
    private function build(string $now): array
    {
        return (new ProductListBuilder())->build(
            ProductVersionsProvider::getProductVersions(),
            new \DateTimeImmutable($now, new \DateTimeZone(self::BERLIN))
        );
    }

    /**
     * @param ProductList[] $productLists
     * @return array<int, array{0: string, 1: string|null, 2: int}>
     */
    private function summarize(array $productLists): array
    {
        $summary = [];
        foreach ($productLists as $productList) {
            $summary[$productList->getId()] = [
                $productList->getValidFrom()->format(DATE_ATOM),
                $productList->getValidTo()?->format(DATE_ATOM),
                count($productList->getProducts()),
            ];
        }

        return $summary;
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function buildsTheListsStillValidLikeProdWs(): void
    {
        self::assertSame(
            [
                60 => ['2026-01-01T00:00:00+01:00', '2026-12-31T23:59:59+01:00', 51],
                61 => ['2027-01-01T00:00:00+01:00', null, 43],
            ],
            $this->summarize($this->build('2026-12-14 12:00:00'))
        );
    }

    /**
     * The API does not promise any order of the product versions; the lists are ordered by list ID.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function buildsTheSameListsFromProductVersionsInAnyOrder(): void
    {
        $now = new \DateTimeImmutable('2026-12-14 12:00:00', new \DateTimeZone(self::BERLIN));

        self::assertSame(
            $this->summarize($this->build('2026-12-14 12:00:00')),
            $this->summarize((new ProductListBuilder())->build(
                array_reverse(ProductVersionsProvider::getProductVersions()),
                $now
            ))
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function keepsTheCurrentListUntilItsLastSecond(): void
    {
        self::assertSame([60, 61], array_keys($this->summarize($this->build('2026-12-31 23:59:59'))));
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function dropsTheListOnceTheNextOneStarts(): void
    {
        self::assertSame([61], array_keys($this->summarize($this->build('2027-01-01 00:00:00'))));
    }

    /**
     * On 31.12.2025 list 57 has ended (superseded by 58 on 01.07.2025). Lists 59 and 60 hold the same
     * products and start on the same day, so list 59 ends before it starts and is never valid.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function dropsListsThatEndedOrNeverStart(): void
    {
        self::assertSame(
            [58, 60, 61],
            array_keys($this->summarize($this->build('2025-12-31 12:00:00')))
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function addsAProductVersionToEveryListOfItsRange(): void
    {
        $productLists = $this->build('2026-12-14 12:00:00');

        $listsByProduct = [];
        foreach ($productLists as $productList) {
            foreach ($productList->getProducts() as $product) {
                $listsByProduct[$product->getId() . '-' . $product->getVersion()][] = $productList->getId();
            }
        }

        foreach (ProductVersionsProvider::getProductVersions() as $product) {
            $expected = array_values(array_intersect(
                range($product->getPplVersionMin(), $product->getPplVersionMax()),
                [60, 61]
            ));
            self::assertSame(
                $expected,
                $listsByProduct[$product->getId() . '-' . $product->getVersion()] ?? [],
                sprintf('product %s version %d', $product->getId(), $product->getVersion())
            );
        }
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function keepsTheProductDataOfTheVersion(): void
    {
        $productLists = $this->build('2026-12-14 12:00:00');

        $names = [];
        foreach ($productLists as $productList) {
            foreach ($productList->getProducts() as $product) {
                if ($product->getPPLId() === '10051') {
                    $names[$productList->getId()] = $product->getName();
                }
            }
        }

        self::assertSame([60 => 'Großbrief Intern. GK', 61 => 'Midibrief Intern. GK'], $names);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function buildsNoListWithoutProducts(): void
    {
        self::assertSame(
            [],
            (new ProductListBuilder())->build([], new \DateTimeImmutable('2026-12-14', new \DateTimeZone(self::BERLIN)))
        );
    }
}
