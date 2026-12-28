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
use Infrangible\SecurityPatches\Model\PatchDetector;
use Infrangible\SecurityPatches\Model\PatchFiles;
use Magento\Framework\Exception\LocalizedException;
use RuntimeException;

/**
 * The security patches of Adobe: the monthly ones, which do not change the version of Magento, and the hotfixes.
 */
class AdobePatches implements SourceInterface
{
    /** The list of the patches, which Adobe's own patch-status uses too. */
    public const REGISTRY_URL = 'https://repo.magento.com/patch/patch-registry.json';

    /** The address of a patch file. */
    public const PATCH_URL = 'https://repo.magento.com/patch/%s';

    /** The security bulletins of Adobe. */
    public const BULLETINS_URL = 'https://helpx.adobe.com/security/products/magento.html';

    /** The area of Magento Open Source, whose version is the one of Magento. */
    public const AREA_COMMUNITY = 'CE';

    /**
     * @param HttpClient $httpClient
     * @param Installation $installation
     * @param PatchFiles $patchFiles
     * @param PatchDetector $patchDetector
     * @param Data $data
     */
    public function __construct(
        protected HttpClient $httpClient,
        protected Installation $installation,
        protected PatchFiles $patchFiles,
        protected PatchDetector $patchDetector,
        protected Data $data
    ) {
    }

    /**
     * Returns the patches for the installed versions that the shop does not contain.
     *
     * @return array
     * @phpstan-return list<Finding>
     * @throws LocalizedException
     * @throws RuntimeException
     */
    public function getFindings(): array
    {
        $registry = $this->httpClient->requestJson(self::REGISTRY_URL);
        $patches = $this->getPatches($registry);
        $findings = [];
        $contents = [];

        foreach ($patches as $id => $patch) {
            if (count($this->data->getArray($patch, 'entitlements')) > 0) {
                $findings[] = $this->createFinding(
                    $this->installation->isCommerce() ? Finding::PATCH_LOCKED : Finding::PATCH_COMMERCE_ONLY,
                    $id,
                    $patch
                );

                continue;
            }

            $contents[ $id ] = $this->patchFiles->getContent(
                sprintf(self::PATCH_URL, rawurlencode($this->data->getString($patch, 'file_name'))),
                $this->data->getString($patch, 'sha256')
            );
        }

        foreach ($this->patchDetector->detect($contents) as $id => $state) {
            $code = match ($state[ 'state' ]) {
                PatchDetector::MISSING    => Finding::PATCH_MISSING,
                PatchDetector::INCOMPLETE => Finding::PATCH_INCOMPLETE,
                PatchDetector::UNKNOWN    => Finding::PATCH_UNKNOWN,
                default                   => null
            };

            if ($code !== null) {
                $findings[] = $this->createFinding($code, $id, $patches[ $id ], $state[ 'files' ]);
            }
        }

        return $findings;
    }

    /**
     * Returns the patches for the installed versions, the oldest first.
     *
     * @param array $registry
     * @phpstan-param array<int|string, mixed> $registry
     *
     * @return array
     * @phpstan-return array<string, array<int|string, mixed>>
     * @throws RuntimeException
     */
    private function getPatches(array $registry): array
    {
        $all = $this->data->getArray($registry, 'patches');

        if (count($all) === 0) {
            throw new RuntimeException(sprintf('%s: no patches', self::REGISTRY_URL));
        }

        $versions = $this->getVersions($this->data->getArray($registry, '_areas'));
        $patches = [];

        foreach ($all as $id => $patch) {
            $version = $versions[ $this->data->getString($patch, 'area') ] ?? null;

            if (is_array($patch) && in_array($version, $this->data->getStrings($patch, 'applies_to'), true)) {
                $patches[ (string)$id ] = $patch;
            }
        }

        // patches of the same day build on each other in the order of their names
        uksort(
            $patches,
            fn(string $first, string $second): int => [$this->data->getString($patches[ $first ], 'released'), $first]
                <=> [$this->data->getString($patches[ $second ], 'released'), $second]
        );

        return $patches;
    }

    /**
     * Returns the installed versions of the parts of Magento that have patches.
     *
     * @param array $areas
     * @phpstan-param array<int|string, mixed> $areas
     *
     * @return array
     * @phpstan-return array<string, string>
     */
    private function getVersions(array $areas): array
    {
        $versions = [self::AREA_COMMUNITY => $this->installation->getMagentoVersion()];

        foreach ($areas as $area => $data) {
            $packageName = $this->data->getString($data, 'composer_package');
            $version = $packageName === '' ? null : $this->installation->getPackageVersion($packageName);

            if ($version !== null) {
                $versions[ (string)$area ] = $version;
            }
        }

        return $versions;
    }

    /**
     * Creates the problem of a patch.
     *
     * @param string $code
     * @param string $id
     * @param array $patch
     * @param array $files
     *
     * @phpstan-param array<int|string, mixed> $patch
     * @phpstan-param list<string> $files
     *
     * @return Finding
     */
    private function createFinding(string $code, string $id, array $patch, array $files = []): Finding
    {
        $cves = $this->data->getStrings($patch, 'cves');
        $isUncertain = $code === Finding::PATCH_UNKNOWN || $code === Finding::PATCH_LOCKED;

        return new Finding(
            $code,
            $id,
            // patches without security holes correct earlier ones
            $isUncertain || count($cves) === 0 ? Finding::SEVERITY_WARNING : Finding::SEVERITY_CRITICAL,
            $id,
            implode(', ', $files),
            '',
            self::BULLETINS_URL,
            $this->data->getString($patch, 'released'),
            $cves
        );
    }
}
