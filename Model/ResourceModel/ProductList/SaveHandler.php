<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Model\ResourceModel\ProductList;

use DeutschePost\Internetmarke\Model\ProductList\ProductList;
use DeutschePost\Sdk\Internetmarke\Api\Data\ContractProductInterface;
use Magento\Framework\App\ResourceConnection;

/**
 * Low-level product list access.
 *
 * The model/resource model/collection triad is needed nowhere
 * in the application right now, so we speed things up by
 * accessing data directly via the connection.
 *
 * We also operate directly on the SDK data. Mapping it all
 * to application models is avoided for the same reason.
 */
class SaveHandler
{
    private const LIST_TABLE = 'deutschepost_product_list';
    private const SALES_PRODUCT_TABLE = 'deutschepost_product_sales';

    /**
     * @var ResourceConnection
     */
    protected $resourceConnection;

    public function __construct(ResourceConnection $resourceConnection)
    {
        $this->resourceConnection = $resourceConnection;
    }

    /**
     * Replace all stored product lists and their sales products.
     *
     * @param ProductList[] $productLists
     * @param ContractProductInterface[] $contractProducts
     * @throws \Exception
     */
    public function save(array $productLists, array $contractProducts): void
    {
        $listData = [];
        $salesData = [];

        $contractPrices = [];
        foreach ($contractProducts as $contractProduct) {
            $contractPrices[$contractProduct->getProductCode()] = $contractProduct->getPrice();
        }

        $utcTz = new \DateTimeZone('UTC');

        foreach ($productLists as $productList) {
            $validFrom = $productList->getValidFrom();
            $validTo = $productList->getValidTo();

            $listData[] = [
                'list_id' => $productList->getId(),
                'valid_from' => $validFrom->setTimezone($utcTz)->format('Y-m-d H:i:s'),
                'valid_to' => $validTo ? $validTo->setTimezone($utcTz)->format('Y-m-d H:i:s') : null,
            ];

            foreach ($productList->getProducts() as $product) {
                $weight = $product->getWeight();
                $key = sprintf('%s-%s', $product->getId(), $productList->getId());
                $salesData[$key] = [
                    'product_id' => (int) $product->getId(),
                    'product_list_id' => $productList->getId(),
                    'ppl_id' => (int) $product->getPPLId(),
                    'version' => $product->getVersion(),
                    'name' => $product->getName(),
                    'destination' => $product->getDestination(),
                    'min_length' => $product->getLength()->getMin(),
                    'max_length' => $product->getLength()->getMax(),
                    'min_width' => $product->getWidth()->getMin(),
                    'max_width' => $product->getWidth()->getMax(),
                    'min_height' => $product->getHeight()->getMin(),
                    'max_height' => $product->getHeight()->getMax(),
                    'min_weight' => $weight?->getMin(),
                    'max_weight' => $weight?->getMax(),
                    'price' => (int) round($product->getPrice()->getAmount() * 100),
                    'contract_price' => $contractPrices[(int) $product->getPPLId()] ?? null,
                ];
            }
        }

        $connection = $this->resourceConnection->getConnection();
        $connection->beginTransaction();

        try {
            // deleting the lists cascades to their sales products
            $connection->delete($this->resourceConnection->getTableName(self::LIST_TABLE));

            $connection->insertMultiple(
                $this->resourceConnection->getTableName(self::LIST_TABLE),
                $listData
            );
            $connection->insertMultiple(
                $this->resourceConnection->getTableName(self::SALES_PRODUCT_TABLE),
                array_values($salesData)
            );

            $connection->commit();
        } catch (\Exception $exception) {
            $connection->rollBack();
            throw $exception;
        }
    }
}
