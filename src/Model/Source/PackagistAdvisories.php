<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Source;

use Infrangible\SecurityPatches\Model\Config;
use Infrangible\SecurityPatches\Model\Data;
use Infrangible\SecurityPatches\Model\Finding;
use Infrangible\SecurityPatches\Model\HttpClient;
use Infrangible\SecurityPatches\Model\Installation;
use Infrangible\SecurityPatches\Model\SolutionFinder;
use Magento\Framework\Exception\LocalizedException;
use RuntimeException;

/**
 * The security holes of packages from packagist.org, the same as of "composer audit".
 */
class PackagistAdvisories implements SourceInterface
{
    /** The security holes of the sent packages. */
    public const URL = 'https://packagist.org/api/security-advisories/';

    /** The severities that are no reason to hurry. */
    public const LIMITED_SEVERITIES = ['low', 'medium'];

    /**
     * @param HttpClient $httpClient
     * @param Installation $installation
     * @param PackageVersions $packageVersions
     * @param Config $config
     * @param Data $data
     * @param SolutionFinder $solutionFinder
     */
    public function __construct(
        protected HttpClient $httpClient,
        protected Installation $installation,
        protected PackageVersions $packageVersions,
        protected Config $config,
        protected Data $data,
        protected SolutionFinder $solutionFinder
    ) {
    }

    /**
     * Returns the security holes of the installed packages.
     *
     * @return array
     * @phpstan-return list<Finding>
     * @throws LocalizedException
     * @throws RuntimeException
     */
    public function getFindings(): array
    {
        $versions = $this->config->isPackageCheckEnabled() ? $this->installation->getPackagistPackages() : [];

        if (count($versions) === 0) {
            return [];
        }

        $result = $this->httpClient->requestJson(self::URL, ['packages' => array_keys($versions)]);
        $findings = [];

        foreach ($this->data->getArray($result, 'advisories') as $packageName => $advisories) {
            $version = $versions[ $packageName ] ?? '';

            foreach (is_array($advisories) ? $advisories : [] as $advisory) {
                if ($this->packageVersions->isAffected($version, $this->getAffected($advisory))) {
                    $findings[] = $this->createFinding((string)$packageName, $version, $advisory);
                }
            }
        }

        return $findings;
    }

    /**
     * Returns the affected versions of a security hole.
     *
     * @param mixed $advisory
     *
     * @return string
     */
    private function getAffected(mixed $advisory): string
    {
        return $this->data->getString($advisory, 'affectedVersions');
    }

    /**
     * Creates the problem of a package.
     *
     * @param string $packageName
     * @param string $version
     * @param mixed $advisory
     *
     * @return Finding
     * @throws LocalizedException
     */
    private function createFinding(string $packageName, string $version, mixed $advisory): Finding
    {
        $cve = $this->data->getString($advisory, 'cve');
        $isLimited = in_array($this->data->getString($advisory, 'severity'), self::LIMITED_SEVERITIES, true);

        return new Finding(
            Finding::PACKAGE_VULNERABLE,
            $this->data->getString($advisory, 'advisoryId'),
            $isLimited ? Finding::SEVERITY_WARNING : Finding::SEVERITY_CRITICAL,
            $packageName,
            $version,
            $this->data->getString($advisory, 'title'),
            $this->data->getLink($advisory, 'link'),
            substr($this->data->getString($advisory, 'reportedAt'), 0, 10),
            $cve === '' ? [] : [$cve],
            $this->solutionFinder->findRelease($packageName, $version, $this->getAffected($advisory))
        );
    }
}
