<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestCase\Shipping;

use DeutschePost\Internetmarke\Model\ProductList\SalesProductCollectionLoader;
use DeutschePost\Internetmarke\Model\ResourceModel\ProductList\SaveHandler;
use DeutschePost\Internetmarke\Model\Shipping\ProductNameProvider;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\BasicProduct;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\ProductAddition;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\SalesProduct;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\SalesProductComponents;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\SalesProductList;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\Value;
use DeutschePost\Sdk\ProdWS\Service\ProductInformationService\ValueRange;
use Dhl\Paket\Api\ShipmentDateInterface;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Phrase;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\TestFramework\Helper\Bootstrap;
use PHPUnit\Framework\TestCase;

/**
 * Deutsche Post reuses PPL IDs with a new meaning when a new product list takes effect: with PPL 61
 * (01.01.2027) the international "Großbrief" 10051 becomes the "Midibrief" and the "Maxibrief" 10071
 * becomes the "Großbrief". The label is bought from the list valid on the shipment date, so the track
 * title must name the product from that list too, not from the list valid today (DHLGW-1606).
 *
 * @magentoAppArea adminhtml
 * @magentoDbIsolation enabled
 */
class ProductNameProviderTest extends TestCase
{
    /**
     * ProdWS delivers the validity in German time: PPL 60 until 31.12.2026 23:59:59 +01:00, PPL 61 from
     * 01.01.2027 00:00:00 +01:00.
     *
     * @param array<string, string> $names product name by PPL ID
     */
    private function createProductList(int $listId, string $validFrom, ?string $validTo, array $names): SalesProductList
    {
        $price = new Value('EUR', 3.8);
        $length = new ValueRange('mm', 140.0, 381.0);
        $width = new ValueRange('mm', 90.0, 305.0);
        $height = new ValueRange('mm', 0.0, 20.0);
        $weight = new ValueRange('g', 0.0, 500.0);
        $from = new \DateTime($validFrom);
        $to = $validTo ? new \DateTime($validTo) : null;

        $salesProducts = [];
        $position = 0;
        foreach ($names as $pplId => $name) {
            // product IDs are SMALLINT: list ID, position, kind
            $position++;
            $basicProduct = new BasicProduct(
                "{$listId}{$position}1",
                $name,
                1,
                'international',
                $price,
                $length,
                $width,
                $height,
                $weight,
                $from,
                $to
            );

            $salesProducts[] = new SalesProduct(
                "{$listId}{$position}2",
                $name,
                1,
                (string) $pplId,
                'international',
                $price,
                $length,
                $width,
                $height,
                $weight,
                new SalesProductComponents(
                    $basicProduct,
                    [
                        new ProductAddition(
                            "{$listId}{$position}3",
                            'Einschreiben',
                            1,
                            'international',
                            $price,
                            $from,
                            $to
                        ),
                    ]
                )
            );
        }

        return new SalesProductList($listId, $from, $to, $salesProducts);
    }

    /**
     * @param string $utcNow "today", pinned so that the shipment date alone decides the list
     * @param string|null $shipmentDate German time; null: the shipment date cannot be calculated
     */
    private function createNameProvider(string $utcNow, ?string $shipmentDate): ProductNameProvider
    {
        $date = $this->createStub(DateTime::class);
        $date->method('gmtDate')->willReturn($utcNow);

        $shipmentDateProvider = $this->createStub(ShipmentDateInterface::class);
        if ($shipmentDate === null) {
            // not a phrase literal: the i18n check would require a translation for it
            $message = 'Failed to calculate next possible shipment date.';
            $shipmentDateProvider->method('getDate')->willThrowException(new LocalizedException(new Phrase($message)));
        } else {
            $shipmentDateProvider->method('getDate')->willReturn(
                new \DateTimeImmutable($shipmentDate, new \DateTimeZone('Europe/Berlin'))
            );
        }

        $objectManager = Bootstrap::getObjectManager();

        return $objectManager->create(ProductNameProvider::class, [
            'collectionLoader' => $objectManager->create(SalesProductCollectionLoader::class, ['date' => $date]),
            'shipmentDate' => $shipmentDateProvider,
        ]);
    }

    /**
     * @return array<string, array{0: string, 1: string|null, 2: string, 3: string}>
     */
    public static function dateProvider(): array
    {
        return [
            'last second of PPL 60, 10051' => [
                '2026-12-31 22:00:00',
                '2026-12-31 23:59:59',
                '10051',
                'Großbrief Intern. GK',
            ],
            'first second of PPL 61, 10051' => [
                '2026-12-31 22:00:00',
                '2027-01-01 00:00:00',
                '10051',
                'Midibrief Intern. GK',
            ],
            'last second of PPL 60, 10071' => [
                '2026-12-31 22:00:00',
                '2026-12-31 23:59:59',
                '10071',
                'Maxibrief Intern. bis 1.000g',
            ],
            'first second of PPL 61, 10071' => [
                '2026-12-31 22:00:00',
                '2027-01-01 00:00:00',
                '10071',
                'Großbrief Intern. bis 1.000g',
            ],
            'cut-off times invalid, the list valid today is used' => [
                '2026-12-31 22:00:00',
                null,
                '10051',
                'Großbrief Intern. GK',
            ],
            'shipped in PPL 61 after the cut-off of 31.12.' => [
                '2026-12-31 17:00:00',
                '2027-01-04 00:00:00',
                '10051',
                'Midibrief Intern. GK',
            ],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('dateProvider')]
    #[\PHPUnit\Framework\Attributes\Test]
    public function nameComesFromListValidOnTheShipmentDate(
        string $utcNow,
        ?string $shipmentDate,
        string $pplId,
        string $expectedName
    ): void {
        Bootstrap::getObjectManager()->create(SaveHandler::class)->save(
            [
                $this->createProductList(60, '2026-01-01 00:00:00+01:00', '2026-12-31 23:59:59+01:00', [
                    '10051' => 'Großbrief Intern. GK',
                    '10071' => 'Maxibrief Intern. bis 1.000g',
                ]),
                $this->createProductList(61, '2027-01-01 00:00:00+01:00', null, [
                    '10051' => 'Midibrief Intern. GK',
                    '10071' => 'Großbrief Intern. bis 1.000g',
                ]),
            ],
            []
        );

        self::assertSame($expectedName, $this->createNameProvider($utcNow, $shipmentDate)->getName($pplId));
    }
}
