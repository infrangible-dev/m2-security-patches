<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model\Source;

use Infrangible\SecurityPatches\Model\PatchDetector;
use Infrangible\SecurityPatches\Model\PatchFiles;
use Infrangible\SecurityPatches\Model\Source\AdobePatches;
use Magento\Framework\Exception\LocalizedException;
use RuntimeException;

/**
 * Tests the comparison with the list of the patches of Adobe.
 */
class AdobePatchesTest extends SourceTestCase
{
    /**
     * Creates an entry of the list.
     *
     * @param string $version
     * @param string $area
     * @param string $released
     * @param list<string> $cves
     * @param list<string> $entitlements
     *
     * @return array<string, mixed>
     */
    private function createPatch(
        string $version,
        string $area,
        string $released,
        array $cves = ['CVE-2026-1'],
        array $entitlements = []
    ): array {
        return [
            'applies_to'   => [$version],
            'area'         => $area,
            'released'     => $released,
            'cves'         => $cves,
            'file_name'    => 'a.diff',
            'sha256'       => 'a',
            'entitlements' => $entitlements
        ];
    }

    /**
     * Only the patches for the installed versions count, and they are compared in the order of their release.
     *
     * @throws LocalizedException
     */
    public function testReportsThePatchesOfTheInstalledVersions(): void
    {
        $patchFiles = $this->createStub(PatchFiles::class);
        $patchFiles->method('getContent')->willReturn('patch');

        $patchDetector = $this->createMock(PatchDetector::class);
        $patchDetector->expects($this->once())
            ->method('detect')
            ->with(['old' => 'patch', 'fix' => 'patch', 'new' => 'patch', 'odd' => 'patch'])
            ->willReturn(
                [
                    'old' => ['state' => PatchDetector::INSTALLED, 'files' => []],
                    'fix' => ['state' => PatchDetector::MISSING, 'files' => []],
                    'new' => ['state' => PatchDetector::MISSING, 'files' => []],
                    'odd' => ['state' => PatchDetector::UNKNOWN, 'files' => ['x.php']]
                ]
            );

        $registry = [
            '_areas'  => ['EE' => ['composer_package' => 'magento/product-enterprise-edition']],
            'patches' => [
                'new'      => $this->createPatch('2.4.9', 'CE', '2026-09-08'),
                'odd'      => $this->createPatch('2.4.9', 'CE', '2026-10-13'),
                'old'      => $this->createPatch('2.4.9', 'CE', '2026-07-14'),
                'fix'      => $this->createPatch('2.4.9', 'CE', '2026-08-11', []),
                'other'    => $this->createPatch('2.4.8-p5', 'CE', '2026-07-14'),
                'commerce' => $this->createPatch('2.4.9', 'EE', '2026-07-14'),
                'locked'   => $this->createPatch('2.4.9', 'CE', '2026-11-10', ['CVE-2026-2'], ['ee'])
            ]
        ];

        $source = new AdobePatches(
            $this->createHttpClient($registry),
            $this->createInstallation('2.4.9'),
            $patchFiles,
            $patchDetector,
            $this->createData()
        );

        $this->assertSame(
            [
                'patch_commerce_only locked critical',
                'patch_missing fix warning',
                'patch_missing new critical',
                'patch_unknown odd warning'
            ],
            $this->describe($source->getFindings())
        );
    }

    /**
     * A list without patches is an error, not a secure shop.
     *
     * @throws LocalizedException
     */
    public function testRefusesAnEmptyList(): void
    {
        $source = new AdobePatches(
            $this->createHttpClient([]),
            $this->createInstallation('2.4.9'),
            $this->createStub(PatchFiles::class),
            $this->createStub(PatchDetector::class),
            $this->createData()
        );

        $this->expectException(RuntimeException::class);

        $source->getFindings();
    }
}
