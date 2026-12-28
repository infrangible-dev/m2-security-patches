<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model\Source;

use Infrangible\SecurityPatches\Model\Source\MagentoRelease;

/**
 * Tests the comparison with the security releases of Magento.
 */
class MagentoReleaseTest extends SourceTestCase
{
    /**
     * Returns the problems with the releases of 2.4.8.
     *
     * @param string $installed
     *
     * @return list<string>
     */
    private function getProblems(string $installed): array
    {
        $tags = array_map(
            static fn(string $name): array => ['ref' => 'refs/tags/' . $name],
            ['2.4.8', '2.4.8-beta1', '2.4.8-p2', '2.4.8-p10', '2.4.8-p9']
        );

        $source = new MagentoRelease(
            $this->createHttpClient($tags),
            $this->createInstallation($installed),
            $this->createData()
        );

        return $this->describe($source->getFindings());
    }

    /**
     * An older release is a problem, the newest one and development versions are not.
     */
    public function testReportsOldReleases(): void
    {
        $this->assertSame(['magento_outdated magento-2.4.8-p10 critical'], $this->getProblems('2.4.8'));
        $this->assertSame(['magento_outdated magento-2.4.8-p10 critical'], $this->getProblems('2.4.8-p9'));
        $this->assertSame([], $this->getProblems('2.4.8-p10'));
        $this->assertSame([], $this->getProblems('2.4-develop'));
    }
}
