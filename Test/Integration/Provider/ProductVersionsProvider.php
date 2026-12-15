<?php

/**
 * See LICENSE.md for license details.
 */

declare(strict_types=1);

namespace DeutschePost\Internetmarke\Test\Integration\Provider;

use DeutschePost\Internetmarke\Test\Integration\TestDouble\HttpResponseFactory;
use DeutschePost\Internetmarke\Test\Integration\TestDouble\QueueHttpClient;
use DeutschePost\Sdk\InternetmarkeProducts\Api\Data\SalesProductInterface;
use DeutschePost\Sdk\InternetmarkeProducts\Service\ServiceFactory;
use Psr\Log\NullLogger;

/**
 * Sales product versions as the Products API delivered them on 14.12.2026.
 *
 * The fixture holds all 92 product versions of the live response (PPL 57 to 61), reduced to the
 * fields the SDK reads. It is mapped by the real SDK, only the HTTP transport is replaced.
 */
class ProductVersionsProvider
{
    public const FIXTURE = __DIR__ . '/_files/productVersions.json';

    /**
     * @return SalesProductInterface[]
     */
    public static function getProductVersions(): array
    {
        $httpClient = new QueueHttpClient();
        $httpClient->addResponse(HttpResponseFactory::fromFixture(self::FIXTURE));

        return (new ServiceFactory('test-api-key', new NullLogger(), $httpClient))
            ->createProductService()
            ->getProductVersions();
    }
}
