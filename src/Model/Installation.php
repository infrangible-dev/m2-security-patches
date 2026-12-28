<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model;

use Composer\InstalledVersions;
use FeWeDev\Base\Variables;
use Magento\Framework\App\Filesystem\DirectoryList;
use Magento\Framework\App\ProductMetadataInterface;
use Magento\Framework\Exception\FileSystemException;
use Magento\Framework\Filesystem;
use Magento\Framework\Filesystem\Directory\ReadInterface;
use Magento\Framework\Serialize\Serializer\Json;

/**
 * The installed versions and files of the shop.
 */
class Installation
{
    /** The package with the version of Magento Open Source, which is also part of Adobe Commerce. */
    public const PACKAGE_COMMUNITY = 'magento/product-community-edition';

    /** The package of Adobe Commerce. */
    public const PACKAGE_ENTERPRISE = 'magento/product-enterprise-edition';

    /** Packages with this address were installed from packagist.org. */
    public const PACKAGIST_URL = 'https://packagist.org/';

    /**
     * @param ProductMetadataInterface $productMetadata
     * @param Filesystem $filesystem
     * @param Json $json
     * @param Variables $variables
     */
    public function __construct(
        protected ProductMetadataInterface $productMetadata,
        protected Filesystem $filesystem,
        protected Json $json,
        protected Variables $variables
    ) {
    }

    /**
     * Returns the version of Magento, for example "2.4.8-p5".
     *
     * @return string
     */
    public function getMagentoVersion(): string
    {
        return $this->getPackageVersion(self::PACKAGE_COMMUNITY) ?? $this->productMetadata->getVersion();
    }

    /**
     * Checks whether the shop uses Adobe Commerce.
     *
     * @return bool
     */
    public function isCommerce(): bool
    {
        return $this->getPackageVersion(self::PACKAGE_ENTERPRISE) !== null;
    }

    /**
     * Returns the installed version of a package.
     *
     * @param string $packageName
     *
     * @return string|null null if the package is not installed
     */
    public function getPackageVersion(string $packageName): ?string
    {
        // replaced packages are known without a version
        return InstalledVersions::isInstalled($packageName) ? InstalledVersions::getPrettyVersion($packageName) : null;
    }

    /**
     * Returns the packages that were installed from packagist.org.
     *
     * The names of other packages, for example of private ones, are nobody's business.
     *
     * @return array
     * @phpstan-return array<string, string> package name => version
     * @throws FileSystemException
     */
    public function getPackagistPackages(): array
    {
        $installed = $this->json->unserialize($this->getRoot()->readFile('vendor/composer/installed.json'));
        $packages = is_array($installed) ? $installed[ 'packages' ] ?? null : null;
        $versions = [];

        foreach (is_array($packages) ? $packages : [] as $package) {
            if (! is_array($package)) {
                continue;
            }

            $url = $this->variables->stringValueOrDefault($package[ 'notification-url' ] ?? null);
            $name = $this->variables->stringValueOrDefault($package[ 'name' ] ?? null);

            if ($name !== '' && str_starts_with($url, self::PACKAGIST_URL)) {
                $versions[ $name ] = $this->variables->stringValueOrDefault($package[ 'version' ] ?? null);
            }
        }

        return $versions;
    }

    /**
     * Returns the content of a file.
     *
     * @param string $path the path from the directory of Magento
     *
     * @return string|null null if the file does not exist
     * @throws FileSystemException
     */
    public function readFile(string $path): ?string
    {
        $root = $this->getRoot();

        return $root->isFile($path) ? $root->readFile($path) : null;
    }

    /**
     * Checks whether a directory exists.
     *
     * @param string $path the path from the directory of Magento
     *
     * @return bool
     */
    public function hasDirectory(string $path): bool
    {
        return $this->getRoot()->isDirectory($path);
    }

    /**
     * Returns the directory of Magento.
     *
     * @return ReadInterface
     */
    private function getRoot(): ReadInterface
    {
        return $this->filesystem->getDirectoryRead(DirectoryList::ROOT);
    }
}
