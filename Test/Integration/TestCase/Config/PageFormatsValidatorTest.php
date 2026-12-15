<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\TestCase\Config;

use DeutschePost\Internetmarke\Api\Data\PageFormatInterface;
use DeutschePost\Internetmarke\Model\Config\ItemValidator\PageFormatsValidator;
use DeutschePost\Internetmarke\Model\Config\ModuleConfig;
use DeutschePost\Internetmarke\Model\ResourceModel\PageFormat\PageFormatCollection;
use DeutschePost\Internetmarke\Model\ResourceModel\PageFormat\PageFormatCollectionFactory;
use Magento\TestFramework\Helper\Bootstrap;
use Netresearch\ShippingCore\Api\Data\Config\ItemValidator\ResultInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class PageFormatsValidatorTest extends TestCase
{
    /**
     * @return mixed[]
     */
    public static function pageFormatStateProvider(): array
    {
        return [
            'no page formats stored' => [0, false, ResultInterface::ERROR, 'Please update page formats.'],
            'page formats stored, none selected' => [110, false, ResultInterface::ERROR, 'Please select a page format.'],
            'page formats stored, one selected' => [110, true, ResultInterface::OK, 'Page formats are available.'],
        ];
    }

    #[Test]
    #[DataProvider('pageFormatStateProvider')]
    public function reportPageFormatState(
        int $availablePageFormats,
        bool $pageFormatSelected,
        string $expectedStatus,
        string $expectedMessage
    ): void {
        $collection = $this->createStub(PageFormatCollection::class);
        $collection->method('getSize')->willReturn($availablePageFormats);
        $collectionFactory = $this->createStub(PageFormatCollectionFactory::class);
        $collectionFactory->method('create')->willReturn($collection);

        $config = $this->createStub(ModuleConfig::class);
        $config->method('getPageFormat')->willReturn(
            $pageFormatSelected ? $this->createStub(PageFormatInterface::class) : null
        );

        /** @var PageFormatsValidator $validator */
        $validator = Bootstrap::getObjectManager()->create(
            PageFormatsValidator::class,
            ['formatsCollectionFactory' => $collectionFactory, 'config' => $config]
        );

        $result = $validator->execute(1);

        self::assertSame($expectedStatus, $result->getStatus());
        self::assertSame($expectedMessage, $result->getMessage()->render());
    }
}
