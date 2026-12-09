<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Model\Shipping;

use DeutschePost\Internetmarke\Api\Data\SalesProductInterface;
use DeutschePost\Internetmarke\Model\ProductList\SalesProduct;
use DeutschePost\Internetmarke\Model\ProductList\SalesProductCollectionLoader;
use Dhl\Paket\Api\ShipmentDateInterface;
use Dhl\Paket\Model\Carrier\Paket;
use Magento\Framework\Exception\LocalizedException;
use Netresearch\ShippingCore\Api\Shipping\ProductNameProviderInterface;

class ProductNameProvider implements ProductNameProviderInterface
{
    /**
     * @var SalesProductCollectionLoader
     */
    private $collectionLoader;

    /**
     * @var ShipmentDateInterface
     */
    private $shipmentDate;

    public function __construct(SalesProductCollectionLoader $collectionLoader, ShipmentDateInterface $shipmentDate)
    {
        $this->collectionLoader = $collectionLoader;
        $this->shipmentDate = $shipmentDate;
    }

    #[\Override]
    public function getCarrierCode(): string
    {
        return Paket::CARRIER_CODE;
    }

    /**
     * Read the product name from the product list valid on the shipment date.
     *
     * Deutsche Post reuses PPL IDs for other products when a new list takes effect. The label is bought
     * from the list valid on the shipment date (see MapRequestStage), which after the cut-off time can
     * already be the next list. The name is not called with a store, so the cut-off times of the
     * default scope apply. The name is read after the label was bought: if no shipment date can be
     * calculated from these cut-off times, the list valid today is used instead of failing.
     */
    #[\Override]
    public function getName(string $productCode): string
    {
        try {
            $collection = $this->collectionLoader->getCollectionByDate($this->shipmentDate->getDate());
        } catch (LocalizedException) {
            $collection = $this->collectionLoader->getCollection();
        }
        $collection->addFieldToFilter(SalesProductInterface::PPL_ID, $productCode);

        /** @var SalesProduct $salesProduct */
        $salesProduct = $collection->getFirstItem();
        return $salesProduct->getName();
    }
}
