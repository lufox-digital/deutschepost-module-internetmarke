<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestCase\Updater;

use DeutschePost\Internetmarke\Model\ProductList\Updater;
use DeutschePost\Internetmarke\Test\Integration\Provider\ProductVersionsProvider;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\HttpMockServiceFactory;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\HttpResponseFactory;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\ProductsHttpMockServiceFactory;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\QueueHttpClient;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests for the product list updater.
 *
 * Exercises ProductList\Updater with the real Products API and Internetmarke SDK code and DB persistence.
 * Both SDKs are mocked only at the HTTP transport level via QueueHttpClient. The Products API responds
 * with the 92 product versions of 14.12.2026 (PPL 57 to 61).
 *
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class ContractProductUpdaterTest extends TestCase
{
    private function createUpdater(QueueHttpClient $productsHttpClient, QueueHttpClient $httpClient): Updater
    {
        $date = $this->createStub(DateTime::class);
        $date->method('gmtDate')->willReturn('2026-12-14 11:00:00');

        return Bootstrap::getObjectManager()->create(Updater::class, [
            'productsServiceFactory' => new ProductsHttpMockServiceFactory($productsHttpClient),
            'internetmarkeFactory' => new HttpMockServiceFactory($httpClient),
            'date' => $date,
        ]);
    }

    private function productVersionsSuccess(): QueueHttpClient
    {
        $productsHttpClient = new QueueHttpClient();
        $productsHttpClient->addResponse(HttpResponseFactory::fromFixture(ProductVersionsProvider::FIXTURE));

        return $productsHttpClient;
    }

    private function contractProductsSuccess(): QueueHttpClient
    {
        $httpClient = new QueueHttpClient();
        $httpClient->addResponse(HttpResponseFactory::authSuccess());
        $httpClient->addResponse(HttpResponseFactory::publicCatalogSuccess());

        return $httpClient;
    }

    /**
     * @return array<int, array{0: string, 1: string|null, 2: int}> valid from, valid to (UTC) and product count by list ID
     */
    private function getStoredLists(): array
    {
        /** @var ResourceConnection $resource */
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();

        $select = $connection->select()
            ->from(['list' => $resource->getTableName('deutschepost_product_list')], ['list_id', 'valid_from', 'valid_to'])
            ->joinLeft(
                ['sales' => $resource->getTableName('deutschepost_product_sales')],
                'sales.product_list_id = list.list_id',
                ['products' => 'COUNT(sales.product_id)']
            )
            ->group('list.list_id')
            ->order('list.list_id');

        $lists = [];
        foreach ($connection->fetchAll($select) as $row) {
            $lists[(int) $row['list_id']] = [$row['valid_from'], $row['valid_to'], (int) $row['products']];
        }

        return $lists;
    }

    /**
     * Happy path: fetches product versions and contract products, persists the supported products of
     * the lists valid today or later. PPL 60 ends 31.12.2026 23:59:59, PPL 61 starts 01.01.2027 (German time).
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function updateProductListsFetchesAndPersists(): void
    {
        $this->createUpdater($this->productVersionsSuccess(), $this->contractProductsSuccess())->updateProductLists();

        self::assertSame(
            [
                60 => ['2025-12-31 23:00:00', '2026-12-31 22:59:59', 19],
                61 => ['2026-12-31 23:00:00', null, 14],
            ],
            $this->getStoredLists()
        );

        /** @var ResourceConnection $resource */
        $resource = Bootstrap::getObjectManager()->get(ResourceConnection::class);
        $connection = $resource->getConnection();
        $row = $connection->fetchRow(
            $connection->select()
                ->from($resource->getTableName('deutschepost_product_sales'))
                ->where('product_list_id = ?', 61)
                ->where('ppl_id = ?', 10051)
        );
        self::assertSame('Midibrief Intern. GK', $row['name']);
        self::assertSame('international', $row['destination']);
        self::assertEquals(380, $row['price']);
        self::assertEquals(500, $row['max_weight']);
        self::assertEquals(20, $row['max_height']);
    }

    /**
     * A second update replaces all product data.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function updateProductListsReplacesExistingData(): void
    {
        foreach ([1, 2] as $run) {
            $this->createUpdater($this->productVersionsSuccess(), $this->contractProductsSuccess())
                ->updateProductLists();
        }

        self::assertSame([60, 61], array_keys($this->getStoredLists()));
        self::assertSame([19, 14], array_column($this->getStoredLists(), 2));
    }

    /**
     * An update without any product must not delete the stored lists.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function updateProductListsKeepsStoredListsOnEmptyResult(): void
    {
        $this->createUpdater($this->productVersionsSuccess(), $this->contractProductsSuccess())->updateProductLists();
        $storedLists = $this->getStoredLists();

        $emptyResponse = new QueueHttpClient();
        $emptyResponse->addResponse(HttpResponseFactory::fromJson(['salesProducts' => []]));

        try {
            $this->createUpdater($emptyResponse, $this->contractProductsSuccess())->updateProductLists();
            self::fail('The update must fail.');
        } catch (CouldNotSaveException $exception) {
            self::assertStringStartsWith('Failed to update product lists: ', $exception->getMessage());
        }

        self::assertSame($storedLists, $this->getStoredLists());
    }

    /**
     * API returns 400 Bad Request — wrapped as CouldNotSaveException.
     *
     * HTTP queue: auth → 400 error response
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function updateProductListsWrapsApiError(): void
    {
        $httpClient = new QueueHttpClient();
        $httpClient->addResponse(HttpResponseFactory::authSuccess());
        $httpClient->addResponse(HttpResponseFactory::error(400, 'badRequest400.json'));

        $this->expectException(CouldNotSaveException::class);
        $this->expectExceptionMessageMatches('/Bad Request/');

        $this->createUpdater($this->productVersionsSuccess(), $httpClient)->updateProductLists();
    }
}
