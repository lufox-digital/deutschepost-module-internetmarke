<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestCase\ProductList;

use DeutschePost\Internetmarke\Model\ProductList\ProductFilter;
use DeutschePost\Internetmarke\Model\ProductList\ProductList;
use DeutschePost\Internetmarke\Model\ProductList\ProductListBuilder;
use DeutschePost\Internetmarke\Model\ProductList\Updater;
use DeutschePost\Internetmarke\Test\Integration\Provider\ProductVersionsProvider;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\HttpMockServiceFactory;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\HttpResponseFactory;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\ProductsHttpMockServiceFactory;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\QueueHttpClient;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\SaveHandlerSpy;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The product list update loads the product versions from the Products API, builds the PPL lists valid
 * today or later, keeps the supported products and saves them with the contract prices (DHLGW-1626).
 *
 * An update that would leave the shop without any product must not replace the stored lists.
 */
class UpdaterTest extends TestCase
{
    private SaveHandlerSpy $saveHandler;

    private QueueHttpClient $productsHttpClient;

    private QueueHttpClient $internetmarkeHttpClient;

    #[\Override]
    protected function setUp(): void
    {
        parent::setUp();

        $this->saveHandler = new SaveHandlerSpy($this->createStub(ResourceConnection::class));
        $this->productsHttpClient = new QueueHttpClient();
        $this->internetmarkeHttpClient = new QueueHttpClient();
        $this->internetmarkeHttpClient->addResponse(HttpResponseFactory::authSuccess());
        $this->internetmarkeHttpClient->addResponse(HttpResponseFactory::publicCatalogSuccess());
    }

    /**
     * @param string $utcNow "today" as the Magento date model reports it
     */
    private function createUpdater(string $utcNow): Updater
    {
        $date = $this->createStub(DateTime::class);
        $date->method('gmtDate')->willReturn($utcNow);

        return new Updater(
            new ProductsHttpMockServiceFactory($this->productsHttpClient),
            new HttpMockServiceFactory($this->internetmarkeHttpClient),
            new ProductListBuilder(),
            new ProductFilter(),
            $this->saveHandler,
            $date,
            new NullLogger()
        );
    }

    /**
     * @param array<int, array<string, mixed>> $salesProducts
     */
    private function addProductsResponse(array $salesProducts): void
    {
        $this->productsHttpClient->addResponse(HttpResponseFactory::fromJson(['salesProducts' => $salesProducts]));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function fixtureProducts(): array
    {
        $fixture = json_decode((string) file_get_contents(ProductVersionsProvider::FIXTURE), true);

        return $fixture['salesProducts'];
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function savesTheSupportedProductsOfTheListsValidTodayOrLater(): void
    {
        $this->addProductsResponse(self::fixtureProducts());

        $this->createUpdater('2026-12-14 11:00:00')->updateProductLists();

        self::assertCount(1, $this->saveHandler->calls);
        [$productLists, $contractProducts] = $this->saveHandler->calls[0];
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
                $productLists
            )
        );
        self::assertCount(2, $contractProducts);
    }

    /**
     * 31.12.2026 23:00 UTC is 01.01.2027 00:00 in Germany: PPL 60 has ended.
     */
    #[\PHPUnit\Framework\Attributes\Test]
    public function takesTodayInGermanTime(): void
    {
        $this->addProductsResponse(self::fixtureProducts());

        $this->createUpdater('2026-12-31 23:00:00')->updateProductLists();

        self::assertSame(
            [61],
            array_map(static fn (ProductList $list) => $list->getId(), $this->saveHandler->calls[0][0])
        );
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function keepsTheStoredListsWhenTheApiReturnsNoProducts(): void
    {
        $this->addProductsResponse([]);

        try {
            $this->createUpdater('2026-12-14 11:00:00')->updateProductLists();
            self::fail('The update must fail.');
        } catch (CouldNotSaveException $exception) {
            self::assertStringStartsWith('Failed to update product lists: ', $exception->getMessage());
        }

        self::assertSame([], $this->saveHandler->calls);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function keepsTheStoredListsWhenNoSupportedProductRemains(): void
    {
        // Standardbrief (PPL ID 1) only, which the module does not offer
        $this->addProductsResponse(array_values(array_filter(
            self::fixtureProducts(),
            static fn (array $product) => $product['identifier'][0]['extProductid'] === '1'
        )));

        try {
            $this->createUpdater('2026-12-14 11:00:00')->updateProductLists();
            self::fail('The update must fail.');
        } catch (CouldNotSaveException $exception) {
            self::assertStringStartsWith('Failed to update product lists: ', $exception->getMessage());
        }

        self::assertSame([], $this->saveHandler->calls);
    }

    #[\PHPUnit\Framework\Attributes\Test]
    public function wrapsApiErrors(): void
    {
        $this->productsHttpClient->addResponse(HttpResponseFactory::fromJson(
            ['status' => 401, 'title' => 'Unauthorized', 'detail' => 'Unauthorized for given resource.'],
            401
        ));

        $this->expectException(CouldNotSaveException::class);

        $this->createUpdater('2026-12-14 11:00:00')->updateProductLists();
    }
}
