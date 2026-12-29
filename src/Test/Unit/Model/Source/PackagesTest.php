<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model\Source;

use Infrangible\SecurityPatches\Model\Config;
use Infrangible\SecurityPatches\Model\HttpClient;
use Infrangible\SecurityPatches\Model\SolutionFinder;
use Infrangible\SecurityPatches\Model\Source\AdobePackages;
use Infrangible\SecurityPatches\Model\Source\PackageVersions;
use Infrangible\SecurityPatches\Model\Source\PackagistAdvisories;
use Magento\Framework\Exception\LocalizedException;

/**
 * Tests the comparison of the packages with known security holes.
 */
class PackagesTest extends SourceTestCase
{
    /**
     * Only installed packages with an affected version are a problem.
     *
     * @throws LocalizedException
     */
    public function testReportsPackagesOfAdobe(): void
    {
        $advisory = [
            'id'       => 'APSB26-1',
            'severity' => 'critical',
            'packages' => ['a/old' => '<1.3', 'a/new' => '<1.3', 'a/development' => '<1.3', 'a/missing' => '<1.3']
        ];

        $source = new AdobePackages(
            $this->createHttpClient(['advisories' => [$advisory]]),
            $this->createInstallation('2.4.9', ['a/old' => '1.2.9', 'a/new' => '1.3.0', 'a/development' => 'dev-main']),
            new PackageVersions(),
            $this->createData(),
            $this->createStub(SolutionFinder::class)
        );

        $this->assertSame(['package_vulnerable APSB26-1-a/old critical'], $this->describe($source->getFindings()));
    }

    /**
     * The severity of Packagist decides, a hole without a severity is critical.
     *
     * @throws LocalizedException
     */
    public function testReportsPackagesFromPackagist(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('isPackageCheckEnabled')->willReturn(true);

        $advisories = [
            ['advisoryId' => 'A', 'affectedVersions' => '<2.0|>=3.0,<3.1', 'severity' => 'medium'],
            ['advisoryId' => 'B', 'affectedVersions' => '<3.1', 'severity' => null],
            ['advisoryId' => 'C', 'affectedVersions' => '<3.0', 'severity' => 'high']
        ];

        $source = new PackagistAdvisories(
            $this->createHttpClient(['advisories' => ['a/b' => $advisories]]),
            $this->createInstallation('2.4.9', ['a/b' => '3.0.5']),
            new PackageVersions(),
            $config,
            $this->createData(),
            $this->createStub(SolutionFinder::class)
        );

        $this->assertSame(
            ['package_vulnerable A warning', 'package_vulnerable B critical'],
            $this->describe($source->getFindings())
        );
    }

    /**
     * Nothing is sent if the check of the packages is disabled.
     *
     * @throws LocalizedException
     */
    public function testSendsNothingIfDisabled(): void
    {
        $config = $this->createStub(Config::class);
        $config->method('isPackageCheckEnabled')->willReturn(false);

        $httpClient = $this->createMock(HttpClient::class);
        $httpClient->expects($this->never())->method('requestJson');

        $source = new PackagistAdvisories(
            $httpClient,
            $this->createInstallation('2.4.9', ['a/b' => '3.0.5']),
            new PackageVersions(),
            $config,
            $this->createData(),
            $this->createStub(SolutionFinder::class)
        );

        $this->assertSame([], $source->getFindings());
    }
}
