<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestCase\ProductList;

use DeutschePost\Internetmarke\Model\ProductList\ProductList;
use DeutschePost\Internetmarke\Model\ResourceModel\ProductList\SaveHandler;
use DeutschePost\Sdk\Internetmarke\Api\Data\ContractProductInterface;
use DeutschePost\Sdk\InternetmarkeProducts\Model\SalesProduct;
use DeutschePost\Sdk\InternetmarkeProducts\Model\Value;
use DeutschePost\Sdk\InternetmarkeProducts\Model\ValueRange;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use PHPUnit\Framework\TestCase;

/**
 * The rows the save handler writes for the lists and sales products of the Products API (DHLGW-1626).
 *
 * Persistence itself is covered by the updater integration tests; this test pins the mapping.
 */
class SaveHandlerRowsTest extends TestCase
{
    /**
     * @var array<int, array{0: string, 1: string|array<int, array<string, mixed>>}>
     */
    private array $writes = [];

    private function createSaveHandler(): SaveHandler
    {
        $connection = $this->createStub(AdapterInterface::class);
        $connection->method('delete')->willReturnCallback(function (string $table) {
            $this->writes[] = ['delete', $table];
            return 0;
        });
        $connection->method('insertMultiple')->willReturnCallback(function (string $table, array $rows) {
            $this->writes[] = [$table, $rows];
            return count($rows);
        });

        $resource = $this->createStub(ResourceConnection::class);
        $resource->method('getConnection')->willReturn($connection);
        $resource->method('getTableName')->willReturnArgument(0);

        return new SaveHandler($resource);
    }

    private function createProduct(?ValueRange $weight, float $price): SalesProduct
    {
        $berlin = new \DateTimeZone('Europe/Berlin');

        return new SalesProduct(
            '11331',
            'Maxibrief Intern. bis 2.000g',
            7,
            '10091',
            'international',
            new Value($price, 'EUR'),
            new ValueRange(140.0, 600.0, 'mm'),
            new ValueRange(90.0, 600.0, 'mm'),
            new ValueRange(0.0, 50.0, 'mm'),
            $weight,
            new \DateTimeImmutable('2026-01-01 00:00:00', $berlin),
            new \DateTimeImmutable('2026-12-31 23:59:59', $berlin),
            60,
            60
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function replacesListsAndSalesProducts(): void
    {
        $berlin = new \DateTimeZone('Europe/Berlin');
        $contractProduct = $this->createStub(ContractProductInterface::class);
        $contractProduct->method('getProductCode')->willReturn(10091);
        $contractProduct->method('getPrice')->willReturn(1690);

        $this->createSaveHandler()->save(
            [
                new ProductList(
                    60,
                    new \DateTimeImmutable('2026-01-01 00:00:00', $berlin),
                    new \DateTimeImmutable('2026-12-31 23:59:59', $berlin),
                    [$this->createProduct(new ValueRange(0.0, 2000.0, 'g'), 17.0)]
                ),
                new ProductList(61, new \DateTimeImmutable('2027-01-01 00:00:00', $berlin), null, []),
            ],
            [$contractProduct]
        );

        self::assertSame(
            [
                ['delete', 'deutschepost_product_list'],
                ['deutschepost_product_list', [
                    ['list_id' => 60, 'valid_from' => '2025-12-31 23:00:00', 'valid_to' => '2026-12-31 22:59:59'],
                    ['list_id' => 61, 'valid_from' => '2026-12-31 23:00:00', 'valid_to' => null],
                ]],
                ['deutschepost_product_sales', [
                    [
                        'product_id' => 11331,
                        'product_list_id' => 60,
                        'ppl_id' => 10091,
                        'version' => 7,
                        'name' => 'Maxibrief Intern. bis 2.000g',
                        'destination' => 'international',
                        'min_length' => 140.0,
                        'max_length' => 600.0,
                        'min_width' => 90.0,
                        'max_width' => 600.0,
                        'min_height' => 0.0,
                        'max_height' => 50.0,
                        'min_weight' => 0.0,
                        'max_weight' => 2000.0,
                        'price' => 1700,
                        'contract_price' => 1690,
                    ],
                ]],
            ],
            $this->writes
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function savesProductsWithoutWeightLimit(): void
    {
        $this->createSaveHandler()->save(
            [new ProductList(60, new \DateTimeImmutable('2026-01-01'), null, [$this->createProduct(null, 0.95)])],
            []
        );

        $salesRow = $this->writes[2][1][0];
        self::assertNull($salesRow['min_weight']);
        self::assertNull($salesRow['max_weight']);
        self::assertNull($salesRow['contract_price']);
    }

    /**
     * 1.15 * 100 is 114.999… in floating point; a cast would store 114 cents.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function roundsThePriceToCents(): void
    {
        $this->createSaveHandler()->save(
            [new ProductList(60, new \DateTimeImmutable('2026-01-01'), null, [$this->createProduct(null, 1.15)])],
            []
        );

        self::assertSame(115, $this->writes[2][1][0]['price']);
    }
}
