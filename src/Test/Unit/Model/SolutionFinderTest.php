<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model;

use Infrangible\SecurityPatches\Model\HttpClient;
use Infrangible\SecurityPatches\Model\Installation;
use Infrangible\SecurityPatches\Model\Solution;
use Infrangible\SecurityPatches\Model\SolutionFinder;
use Infrangible\SecurityPatches\Model\Source\PackageVersions;
use Infrangible\SecurityPatches\Test\Unit\Model\Source\SourceTestCase;
use Magento\Framework\Exception\FileSystemException;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests the search for a version without a security hole.
 */
class SolutionFinderTest extends SourceTestCase
{
    /** The answer of Packagist, where a version only contains what differs from the one before. */
    private const RELEASES = [
        ['version' => '4.0.0-beta1', 'require' => ['php' => '>=8.1']],
        ['version' => 'v3.9.0'],
        ['version' => '3.1.0'],
        ['version' => '2.4.2', 'require' => ['php' => '^7.2 || ^8.0']],
        ['version' => '2.4.1'],
        ['version' => '1.9.0']
    ];

    /**
     * Tests the solutions for the shop, which has version 2.4.1 and PHP 8.3.
     *
     * @throws FileSystemException
     */
    public function testFindsReleases(): void
    {
        $magento = ['magento/product-community-edition 2.4.9' => '^2.0'];

        $this->assertSame('available 2.4.2 ', $this->find('<2.4.2', $magento));
        $this->assertSame('available v3.9.0 ', $this->find('<=3.8.2', []));
        $this->assertSame(
            'blocked v3.9.0 magento/product-community-edition 2.4.9 (^2.0)',
            $this->find('<=3.8.2', $magento)
        );
        $this->assertSame('blocked 3.1.0 PHP 8.0.0', $this->find('<3.1', [], '8.0.0'));
        $this->assertSame('blocked 2.4.2 a/b 1.0.0 (invalid!)', $this->find('<2.4.2', ['a/b 1.0.0' => 'invalid!']));
        // older versions and test versions are no solution
        $this->assertSame('none  ', $this->find('>=2.0,<4.0', []));
    }

    /**
     * The solution is unknown if the versions are not available.
     *
     * @throws FileSystemException
     */
    public function testUnavailableReleases(): void
    {
        $httpClient = $this->createStub(HttpClient::class);
        $httpClient->method('requestJson')->willThrowException(new RuntimeException('HTTP 500'));

        $finder = $this->createFinder($httpClient, $this->createShop([], '8.3.0'));

        $this->assertNull($finder->findRelease('a/b', '2.4.1', '<2.4.2'));
    }

    /**
     * The first version after the affected ones is the solution for packages that are not public.
     *
     * @throws FileSystemException
     */
    public function testFindsNextVersion(): void
    {
        $finder = $this->createFinder(
            $this->createStub(HttpClient::class),
            $this->createShop(['x/y 1.0.0' => '^3.2.0'], '8.3.0')
        );

        $this->assertSame(
            'available 3.3.7 ',
            $this->describeSolution($finder->findNextVersion('a/b', '3.3.5', '<3.3.7'))
        );
        $this->assertSame(
            'blocked 4.0.2 x/y 1.0.0 (^3.2.0)',
            $this->describeSolution($finder->findNextVersion('a/b', '3.3.5', '<2.1|>=3.0,<4.0.2'))
        );
        $this->assertNull($finder->findNextVersion('a/b', '3.3.5', '<=3.3.6'));
    }

    /**
     * Finds the solution for version 2.4.1.
     *
     * @param string $affected
     * @param array<string, string> $constraints
     * @param string $phpVersion
     *
     * @return string
     * @throws FileSystemException
     */
    private function find(string $affected, array $constraints, string $phpVersion = '8.3.0'): string
    {
        $finder = $this->createFinder(
            $this->createHttpClient(['packages' => ['a/b' => self::RELEASES]]),
            $this->createShop($constraints, $phpVersion)
        );

        return $this->describeSolution($finder->findRelease('a/b', '2.4.1', $affected));
    }

    /**
     * Creates the installation.
     *
     * @param array<string, string> $constraints
     * @param string $phpVersion
     *
     * @return Installation
     */
    private function createShop(array $constraints, string $phpVersion): Installation
    {
        $installation = $this->createStub(Installation::class);
        $installation->method('getConstraints')->willReturn($constraints);
        $installation->method('getPhpVersion')->willReturn($phpVersion);

        return $installation;
    }

    /**
     * Creates the object.
     *
     * @param HttpClient $httpClient
     * @param Installation $installation
     *
     * @return SolutionFinder
     */
    private function createFinder(HttpClient $httpClient, Installation $installation): SolutionFinder
    {
        return new SolutionFinder(
            $httpClient,
            $installation,
            new PackageVersions(),
            $this->createData(),
            $this->createStub(LoggerInterface::class)
        );
    }

    /**
     * Returns the values of a solution.
     *
     * @param Solution|null $solution
     *
     * @return string
     */
    private function describeSolution(?Solution $solution): string
    {
        return $solution === null ? '' :
            sprintf('%s %s %s', $solution->state, $solution->version, implode(', ', $solution->blockers));
    }
}
