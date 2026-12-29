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
     * @var list<array<int|string, mixed>>|null
     */
    private ?array $installedPackages = null;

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
        $versions = [];

        foreach ($this->getInstalledPackages() as $package) {
            $url = $this->variables->stringValueOrDefault($package[ 'notification-url' ] ?? null);
            $name = $this->variables->stringValueOrDefault($package[ 'name' ] ?? null);

            if ($name !== '' && str_starts_with($url, self::PACKAGIST_URL)) {
                $versions[ $name ] = $this->variables->stringValueOrDefault($package[ 'version' ] ?? null);
            }
        }

        return $versions;
    }

    /**
     * Returns which versions of a package the shop allows.
     *
     * @param string $packageName
     *
     * @return array
     * @phpstan-return array<string, string> package or file with the requirement => constraint
     * @throws FileSystemException
     */
    public function getConstraints(string $packageName): array
    {
        $constraints = [];
        $project = $this->readFile('composer.json');

        if ($project !== null) {
            $constraints[ 'composer.json' ] = $this->getRequirement($this->json->unserialize($project), $packageName);
        }

        foreach ($this->getInstalledPackages() as $package) {
            $version = $this->variables->stringValueOrDefault($package[ 'version' ] ?? null);
            $name = sprintf('%s %s', $this->variables->stringValueOrDefault($package[ 'name' ] ?? null), $version);

            $constraint = $this->getRequirement($package, $packageName);

            $constraints[ $name ] = str_replace('self.version', $version, $constraint);
        }

        return array_filter($constraints, static fn(string $constraint): bool => $constraint !== '');
    }

    /**
     * Returns the version of PHP without additions of the operating system.
     *
     * @return string
     */
    public function getPhpVersion(): string
    {
        return sprintf('%d.%d.%d', PHP_MAJOR_VERSION, PHP_MINOR_VERSION, PHP_RELEASE_VERSION);
    }

    /**
     * Returns the required version of a package.
     *
     * @param mixed $package the content of a composer.json
     * @param string $packageName
     *
     * @return string empty if the package is not required
     */
    private function getRequirement(mixed $package, string $packageName): string
    {
        $requirements = is_array($package) ? $package[ 'require' ] ?? null : null;

        return $this->variables->stringValueOrDefault(
            is_array($requirements) ? $requirements[ $packageName ] ?? null : null
        );
    }

    /**
     * Returns the data of all installed packages.
     *
     * @return array
     * @phpstan-return list<array<int|string, mixed>>
     * @throws FileSystemException
     */
    private function getInstalledPackages(): array
    {
        if ($this->installedPackages === null) {
            $installed = $this->json->unserialize($this->getRoot()->readFile('vendor/composer/installed.json'));
            $packages = is_array($installed) ? $installed[ 'packages' ] ?? null : null;

            $this->installedPackages = array_values(array_filter(is_array($packages) ? $packages : [], 'is_array'));
        }

        return $this->installedPackages;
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
