<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Model\ProductList;

use DeutschePost\Internetmarke\Model\ResourceModel\ProductList\SaveHandler;
use DeutschePost\Internetmarke\Model\Webservice\InternetmarkeServiceFactoryInterface;
use DeutschePost\Internetmarke\Model\Webservice\ProductsServiceFactoryInterface;
use Magento\Framework\Exception\CouldNotSaveException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Psr\Log\LoggerInterface;

class Updater
{
    public function __construct(
        private readonly ProductsServiceFactoryInterface $productsServiceFactory,
        private readonly InternetmarkeServiceFactoryInterface $internetmarkeFactory,
        private readonly ProductListBuilder $productListBuilder,
        private readonly ProductFilter $productFilter,
        private readonly SaveHandler $saveHandler,
        private readonly DateTime $date,
        private readonly LoggerInterface $logger
    ) {
    }

    /**
     * Replace the stored product lists with the lists valid today or later.
     *
     * The stored lists stay untouched if the update fails or would leave no product.
     *
     * @throws CouldNotSaveException
     */
    public function updateProductLists(): void
    {
        try {
            $products = $this->productsServiceFactory->createProductService()->getProductVersions();
            $now = new \DateTimeImmutable($this->date->gmtDate(), new \DateTimeZone('UTC'));
            $productLists = $this->productFilter->filter($this->productListBuilder->build($products, $now));

            $productCount = array_sum(array_map(
                static fn (ProductList $productList) => count($productList->getProducts()),
                $productLists
            ));
            if ($productCount === 0) {
                throw new \RuntimeException(
                    sprintf('The Products API returned no supported product (%d product versions).', count($products))
                );
            }

            $catalogService = $this->internetmarkeFactory->createCatalogService();
            $prices = $catalogService->getContractProducts();

            $this->saveHandler->save($productLists, $prices);
        } catch (\Exception $exception) {
            $this->logger->error('Product lists update  failed.', ['exception' => $exception]);
            throw new CouldNotSaveException(__('Failed to update product lists: %1', $exception->getMessage()));
        }
    }
}
