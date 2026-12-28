<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model;

use Infrangible\SecurityPatches\Model\Diff\Applier;
use Infrangible\SecurityPatches\Model\Diff\Parser;
use Infrangible\SecurityPatches\Model\Installation;
use Infrangible\SecurityPatches\Model\PatchDetector;
use Magento\Framework\Exception\FileSystemException;
use PHPUnit\Framework\TestCase;

/**
 * Tests which patches the files of the shop contain.
 */
class PatchDetectorTest extends TestCase
{
    /** The first patch changes two files, the second one builds on it in the first file. */
    private const PATCHES = [
        'first'  => "--- a/vendor/a/b/x.php\n+++ b/vendor/a/b/x.php\n@@ -1,3 +1,3 @@\n one\n-1\n+2\n three\n" .
            "--- a/lib/y.php\n+++ b/lib/y.php\n@@ -1,3 +1,3 @@\n one\n-1\n+2\n three\n",
        'second' => "--- a/vendor/a/b/x.php\n+++ b/vendor/a/b/x.php\n@@ -1,3 +1,3 @@\n one\n-2\n+3\n three\n"
    ];

    /**
     * Returns the states of the patches.
     *
     * @param string $packageLine the changed line of the file in the package
     * @param string $libraryLine the changed line of the other file
     * @param bool $hasPackage
     *
     * @return array<string, array{state: string, files: list<string>}>
     * @throws FileSystemException
     */
    private function detect(string $packageLine, string $libraryLine, bool $hasPackage = true): array
    {
        $files = [
            'vendor/a/b/x.php' => sprintf("one\n%s\nthree\n", $packageLine),
            'lib/y.php'        => sprintf("one\n%s\nthree\n", $libraryLine)
        ];

        $installation = $this->createStub(Installation::class);
        $installation->method('hasDirectory')->willReturn($hasPackage);
        $installation->method('readFile')->willReturnCallback(
            static fn(string $path): ?string => $files[ $path ] ?? null
        );

        $states = (new PatchDetector($installation, new Parser(), new Applier()))->detect(self::PATCHES);

        ksort($states);

        return $states;
    }

    /**
     * Installed and missing patches are recognized, also if they change the same line.
     *
     * @throws FileSystemException
     */
    public function testRecognizesInstalledAndMissingPatches(): void
    {
        $installed = ['state' => PatchDetector::INSTALLED, 'files' => []];
        $missing = ['state' => PatchDetector::MISSING, 'files' => []];

        $this->assertSame(['first' => $missing, 'second' => $missing], $this->detect('1', '1'));
        $this->assertSame(['first' => $installed, 'second' => $missing], $this->detect('2', '2'));
        $this->assertSame(['first' => $installed, 'second' => $installed], $this->detect('3', '2'));
    }

    /**
     * A patch that only some files contain is incomplete, with the files without it.
     *
     * @throws FileSystemException
     */
    public function testRecognizesIncompletePatches(): void
    {
        $this->assertSame(
            ['state' => PatchDetector::INCOMPLETE, 'files' => ['lib/y.php']],
            $this->detect('2', '1')[ 'first' ]
        );
    }

    /**
     * Changed files make the state unknown.
     *
     * @throws FileSystemException
     */
    public function testNamesChangedFiles(): void
    {
        $this->assertSame(
            ['state' => PatchDetector::UNKNOWN, 'files' => ['lib/y.php']],
            $this->detect('1', 'other')[ 'first' ]
        );
    }

    /**
     * Packages that the shop does not have need no patches.
     *
     * @throws FileSystemException
     */
    public function testIgnoresRemovedPackages(): void
    {
        $states = $this->detect('1', '2', false);

        $this->assertSame(PatchDetector::INSTALLED, $states[ 'first' ][ 'state' ]);
        $this->assertSame(PatchDetector::NOT_APPLICABLE, $states[ 'second' ][ 'state' ]);
    }
}
