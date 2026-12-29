<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use Composer\Semver\Semver;
use Composer\Semver\VersionParser;
use Infrangible\SecurityPatches\Model\Source\PackageVersions;
use Magento\Framework\Exception\FileSystemException;
use Psr\Log\LoggerInterface;
use RuntimeException;
use UnexpectedValueException;

/**
 * Finds out whether there is a version of a package without a security hole, and whether the shop allows it.
 */
class SolutionFinder
{
    /** The released versions of a package. */
    public const URL = 'https://repo.packagist.org/p2/%s.json';

    /**
     * @var array<string, array<string, string>|null> package name => version => required version of PHP
     */
    private array $releases = [];

    /**
     * @param HttpClient $httpClient
     * @param Installation $installation
     * @param PackageVersions $packageVersions
     * @param Data $data
     * @param LoggerInterface $logging
     */
    public function __construct(
        protected HttpClient $httpClient,
        protected Installation $installation,
        protected PackageVersions $packageVersions,
        protected Data $data,
        protected LoggerInterface $logging
    ) {
    }

    /**
     * Finds the solution for a package from packagist.org.
     *
     * @param string $packageName
     * @param string $version the installed version
     * @param string $affected the versions with the security hole
     *
     * @return Solution|null null if the versions are not available
     * @throws FileSystemException
     */
    public function findRelease(string $packageName, string $version, string $affected): ?Solution
    {
        $releases = $this->getReleases($packageName);

        if ($releases === null) {
            return null;
        }

        $fixes = array_filter(
            $releases,
            fn(string $release): bool => $this->isAllowed($release, sprintf('>%s', $version)) &&
                ! $this->packageVersions->isAffected($release, $affected),
            ARRAY_FILTER_USE_KEY
        );

        return $this->getSolution($packageName, $fixes);
    }

    /**
     * Finds the solution for a package whose versions are not public.
     *
     * The first version without the security hole is the end of the affected ones.
     *
     * @param string $packageName
     * @param string $version the installed version
     * @param string $affected the versions with the security hole, for example "<3.3.7"
     *
     * @return Solution|null null if the affected versions do not tell the next one
     * @throws FileSystemException
     */
    public function findNextVersion(string $packageName, string $version, string $affected): ?Solution
    {
        foreach (explode('|', $affected) as $range) {
            if ($this->packageVersions->isAffected($version, $range) &&
                preg_match('/<\s*(\d[\w.\-]*)\s*$/', $range, $matches) === 1) {

                return $this->getSolution($packageName, [$matches[ 1 ] => '']);
            }
        }

        return null;
    }

    /**
     * Returns the first version that the shop allows, otherwise the first one with the reasons against it.
     *
     * @param string $packageName
     * @param array $fixes
     *
     * @phpstan-param array<string, string> $fixes version => required version of PHP
     *
     * @return Solution
     * @throws FileSystemException
     */
    private function getSolution(string $packageName, array $fixes): Solution
    {
        $constraints = $this->installation->getConstraints($packageName);
        $blocked = null;

        foreach (Semver::sort(array_map('strval', array_keys($fixes))) as $version) {
            $blockers = [];

            foreach ($constraints as $name => $constraint) {
                if (! $this->isAllowed($version, $constraint)) {
                    $blockers[] = sprintf('%s (%s)', $name, $constraint);
                }
            }

            $phpVersion = $this->installation->getPhpVersion();

            if ($fixes[ $version ] !== '' && ! $this->isAllowed($phpVersion, $fixes[ $version ])) {
                $blockers[] = sprintf('PHP %s', $phpVersion);
            }

            if (count($blockers) === 0) {
                return new Solution(Solution::AVAILABLE, $version);
            }

            $blocked ??= new Solution(Solution::BLOCKED, $version, $blockers);
        }

        return $blocked ?? new Solution(Solution::NONE);
    }

    /**
     * Checks whether a version matches a constraint.
     *
     * @param string $version
     * @param string $constraint
     *
     * @return bool
     */
    private function isAllowed(string $version, string $constraint): bool
    {
        try {
            return Semver::satisfies($version, $constraint);
        } catch (UnexpectedValueException) {
            return false;
        }
    }

    /**
     * Returns the stable versions of a package. The holes are reported even if this list is not available.
     *
     * @param string $packageName
     *
     * @return array|null
     * @phpstan-return array<string, string>|null version => required version of PHP
     */
    private function getReleases(string $packageName): ?array
    {
        if (! array_key_exists($packageName, $this->releases)) {
            try {
                $this->releases[ $packageName ] = $this->readReleases($packageName);
            } catch (RuntimeException $exception) {
                $this->logging->warning(sprintf('Security check: %s', $exception->getMessage()));

                $this->releases[ $packageName ] = null;
            }
        }

        return $this->releases[ $packageName ];
    }

    /**
     * Reads the stable versions of a package.
     *
     * @param string $packageName
     *
     * @return array
     * @phpstan-return array<string, string> version => required version of PHP
     * @throws RuntimeException
     */
    private function readReleases(string $packageName): array
    {
        $url = sprintf(self::URL, $packageName);
        $packages = $this->data->getArray($this->httpClient->requestJson($url), 'packages');
        $releases = [];
        $phpVersion = '';

        foreach ($this->data->getArray($packages, $packageName) as $release) {
            // releases only contain what differs from the one before
            if (is_array($release) && array_key_exists('require', $release)) {
                $phpVersion = $this->data->getString($release[ 'require' ], 'php');
            }

            $version = $this->data->getString($release, 'version');

            if ($version !== '' && VersionParser::parseStability($version) === 'stable') {
                $releases[ $version ] = $phpVersion;
            }
        }

        if (count($releases) === 0) {
            throw new RuntimeException(sprintf('%s: no releases', $url));
        }

        return $releases;
    }
}
