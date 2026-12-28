<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model\Source;

use FeWeDev\Base\Variables;
use Infrangible\SecurityPatches\Model\Data;
use Infrangible\SecurityPatches\Model\Finding;
use Infrangible\SecurityPatches\Model\HttpClient;
use Infrangible\SecurityPatches\Model\Installation;
use PHPUnit\Framework\MockObject\Stub;
use PHPUnit\Framework\TestCase;

/**
 * Tests with an installation and answers of the servers.
 */
abstract class SourceTestCase extends TestCase
{
    /**
     * Creates the reader of data.
     *
     * @return Data
     */
    protected function createData(): Data
    {
        return new Data(new Variables());
    }

    /**
     * Creates the client with the answer of the server.
     *
     * @param array<int|string, mixed> $answer
     *
     * @return HttpClient&Stub
     */
    protected function createHttpClient(array $answer): HttpClient&Stub
    {
        $httpClient = $this->createStub(HttpClient::class);
        $httpClient->method('requestJson')->willReturn($answer);

        return $httpClient;
    }

    /**
     * Creates the installation of Magento Open Source.
     *
     * @param string $magentoVersion
     * @param array<string, string> $packages package name => version
     *
     * @return Installation&Stub
     */
    protected function createInstallation(string $magentoVersion, array $packages = []): Installation&Stub
    {
        $installation = $this->createStub(Installation::class);
        $installation->method('getMagentoVersion')->willReturn($magentoVersion);
        $installation->method('isCommerce')->willReturn(false);
        $installation->method('getPackagistPackages')->willReturn($packages);
        $installation->method('getPackageVersion')->willReturnCallback(
            static fn(string $packageName): ?string => $packages[ $packageName ] ?? null
        );

        return $installation;
    }

    /**
     * Returns code, ID and severity of the problems.
     *
     * @param list<Finding> $findings
     *
     * @return list<string>
     */
    protected function describe(array $findings): array
    {
        return array_map(
            static fn(Finding $finding): string => implode(' ', [$finding->code, $finding->id, $finding->severity]),
            $findings
        );
    }
}
