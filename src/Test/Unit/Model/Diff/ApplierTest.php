<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Test\Unit\Model\Diff;

use Infrangible\SecurityPatches\Model\Diff\Applier;
use Infrangible\SecurityPatches\Model\Diff\Parser;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

/**
 * Tests reading patches and applying them to files.
 */
class ApplierTest extends TestCase
{
    /** A patch with one changed line. */
    private const PATCH = "diff --git a/lib/a.php b/lib/a.php\nindex 1..2 100644\n--- a/lib/a.php\n+++ b/lib/a.php\n" .
        "@@ -2,5 +2,6 @@ class A\n two\n three\n-old\n+new\n+--- added\n five\n six\n";

    /**
     * Applies the patch, or undoes it.
     *
     * @param string $patch
     * @param array|null $lines
     * @param bool $reverse
     *
     * @phpstan-param list<string>|null $lines
     *
     * @return array|null|false
     * @phpstan-return list<string>|null|false
     */
    private function apply(string $patch, ?array $lines, bool $reverse = false): array|null|false
    {
        $file = (new Parser())->parse($patch)[ 0 ];

        return (new Applier())->apply($reverse ? $file->reverse() : $file, $lines);
    }

    /**
     * A patch changes the lines, and undoing it restores them.
     */
    public function testAppliesAndUndoesAPatch(): void
    {
        $before = ['one', 'two', 'three', 'old', 'five', 'six'];
        $after = ['one', 'two', 'three', 'new', '--- added', 'five', 'six'];

        $this->assertSame($after, $this->apply(self::PATCH, $before));
        $this->assertSame($before, $this->apply(self::PATCH, $after, true));
        $this->assertFalse($this->apply(self::PATCH, $after));
        $this->assertFalse($this->apply(self::PATCH, $before, true));
        $this->assertFalse($this->apply(self::PATCH, null));
    }

    /**
     * The place may have moved, and the outer unchanged lines may differ.
     */
    public function testFindsAPlaceThatHasMoved(): void
    {
        $this->assertSame(
            ['a', 'b', 'c', 'one', 'other', 'three', 'new', '--- added', 'five', 'other'],
            $this->apply(self::PATCH, ['a', 'b', 'c', 'one', 'other', 'three', 'old', 'five', 'other'])
        );
        $this->assertFalse($this->apply(self::PATCH, ['one', 'two', 'other', 'old', 'five', 'six']));
    }

    /**
     * Patches can create and delete files.
     */
    public function testCreatesAndDeletesFiles(): void
    {
        $patch = "--- /dev/null\n+++ b/lib/new.php\n@@ -0,0 +1,2 @@\n+one\n+two\n\\ No newline at end of file\n";

        $this->assertSame(['one', 'two'], $this->apply($patch, null));
        $this->assertFalse($this->apply($patch, ['other']));
        $this->assertNull($this->apply($patch, ['one', 'two'], true));
        $this->assertFalse($this->apply($patch, ['one'], true));
    }

    /**
     * Files outside of Magento are not read.
     */
    public function testRefusesFilesOutsideOfMagento(): void
    {
        $this->expectException(UnexpectedValueException::class);

        (new Parser())->parse("--- a/../secret\n+++ b/../secret\n@@ -1 +1 @@\n-a\n+b\n");
    }

    /**
     * A patch that was cut off is not used.
     */
    public function testRefusesAnIncompletePatch(): void
    {
        $this->expectException(UnexpectedValueException::class);

        (new Parser())->parse("--- a/lib/a.php\n+++ b/lib/a.php\n@@ -1,3 +1,3 @@\n one\n-a\n");
    }
}
