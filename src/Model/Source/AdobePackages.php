<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Source;

use Infrangible\SecurityPatches\Model\Data;
use Infrangible\SecurityPatches\Model\Finding;
use Infrangible\SecurityPatches\Model\HttpClient;
use Infrangible\SecurityPatches\Model\Installation;
use Infrangible\SecurityPatches\Model\SolutionFinder;
use Magento\Framework\Exception\LocalizedException;
use RuntimeException;

/**
 * The security holes that Adobe fixes with new versions of single packages. They are neither in Adobe's list of the
 * patches nor known to Packagist, so they are maintained in the file advisories.json of this module. The shop reads the
 * newest version of the file, without an update of the module.
 */
class AdobePackages implements SourceInterface
{
    /** The newest version of the file. */
    public const URL =
        'https://raw.githubusercontent.com/infrangible-dev/m2-security-patches/master/src/etc/advisories.json';

    /**
     * @param HttpClient $httpClient
     * @param Installation $installation
     * @param PackageVersions $packageVersions
     * @param Data $data
     * @param SolutionFinder $solutionFinder
     */
    public function __construct(
        protected HttpClient $httpClient,
        protected Installation $installation,
        protected PackageVersions $packageVersions,
        protected Data $data,
        protected SolutionFinder $solutionFinder
    ) {
    }

    /**
     * Returns the security holes of the installed packages of Adobe.
     *
     * @return array
     * @phpstan-return list<Finding>
     * @throws LocalizedException
     * @throws RuntimeException
     */
    public function getFindings(): array
    {
        $findings = [];

        foreach ($this->data->getArray($this->httpClient->requestJson(self::URL), 'advisories') as $advisory) {
            foreach ($this->data->getArray($advisory, 'packages') as $packageName => $affected) {
                $version = $this->installation->getPackageVersion((string)$packageName) ?? '';

                if (is_string($affected) && $this->packageVersions->isAffected($version, $affected)) {
                    $findings[] = $this->createFinding((string)$packageName, $version, $affected, $advisory);
                }
            }
        }

        return $findings;
    }

    /**
     * Creates the problem of a package.
     *
     * @param string $packageName
     * @param string $version
     * @param string $affected
     * @param mixed $advisory
     *
     * @return Finding
     * @throws LocalizedException
     */
    private function createFinding(
        string $packageName,
        string $version,
        string $affected,
        mixed $advisory
    ): Finding {
        $id = $this->data->getString($advisory, 'id');
        $isCritical = $this->data->getString($advisory, 'severity') === Finding::SEVERITY_CRITICAL;

        return new Finding(
            Finding::PACKAGE_VULNERABLE,
            sprintf('%s-%s', $id, $packageName),
            $isCritical ? Finding::SEVERITY_CRITICAL : Finding::SEVERITY_WARNING,
            $packageName,
            $version,
            $this->data->getString($advisory, 'title'),
            $this->data->getLink($advisory, 'link'),
            $this->data->getString($advisory, 'released'),
            $this->data->getStrings($advisory, 'cves'),
            $this->solutionFinder->findNextVersion($packageName, $version, $affected)
        );
    }
}
