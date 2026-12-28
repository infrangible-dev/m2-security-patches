<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Source;

use Composer\Semver\Comparator;
use Infrangible\SecurityPatches\Model\Data;
use Infrangible\SecurityPatches\Model\Finding;
use Infrangible\SecurityPatches\Model\HttpClient;
use Infrangible\SecurityPatches\Model\Installation;
use RuntimeException;

/**
 * The security releases of Magento, for example 2.4.8-p5. The monthly patches only fit the newest one.
 */
class MagentoRelease implements SourceInterface
{
    /** The releases of Magento Open Source. */
    public const TAGS_URL = 'https://api.github.com/repos/magento/magento2/git/matching-refs/tags/%s';

    /** The description of the releases. */
    public const RELEASES_URL = 'https://experienceleague.adobe.com/en/docs/commerce-operations/release/versions';

    /**
     * @param HttpClient $httpClient
     * @param Installation $installation
     * @param Data $data
     */
    public function __construct(
        protected HttpClient $httpClient,
        protected Installation $installation,
        protected Data $data
    ) {
    }

    /**
     * Returns the newest security release if the shop uses an older one.
     *
     * @return array
     * @phpstan-return list<Finding>
     * @throws RuntimeException
     */
    public function getFindings(): array
    {
        $installed = $this->installation->getMagentoVersion();

        // versions of development branches cannot be compared
        if (preg_match('/^(\d+\.\d+\.\d+)(?:-\w+)?$/', $installed, $matches) !== 1) {
            return [];
        }

        $newest = $installed;

        foreach ($this->getReleases($matches[ 1 ]) as $release) {
            if (Comparator::greaterThan($release, $newest)) {
                $newest = $release;
            }
        }

        if ($newest === $installed) {
            return [];
        }

        return [
            new Finding(
                Finding::MAGENTO_OUTDATED,
                sprintf('magento-%s', $newest),
                Finding::SEVERITY_CRITICAL,
                $installed,
                $newest,
                '',
                self::RELEASES_URL
            )
        ];
    }

    /**
     * Returns the stable releases of a version.
     *
     * @param string $version for example "2.4.8"
     *
     * @return array
     * @phpstan-return list<string>
     * @throws RuntimeException
     */
    private function getReleases(string $version): array
    {
        $releases = [];

        foreach ($this->httpClient->requestJson(sprintf(self::TAGS_URL, $version)) as $tag) {
            $name = substr($this->data->getString($tag, 'ref'), strlen('refs/tags/'));

            if (preg_match('/^' . preg_quote($version, '/') . '(?:-p\d+)?$/', $name) === 1) {
                $releases[] = $name;
            }
        }

        if (count($releases) === 0) {
            throw new RuntimeException(sprintf('%s: no releases', sprintf(self::TAGS_URL, $version)));
        }

        return $releases;
    }
}
