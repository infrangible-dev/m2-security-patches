<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Diff;

/**
 * A changed place of a file: the lines before and after the change, with the unchanged lines around it.
 */
class Hunk
{
    /**
     * @param int $oldStart the number of the first line before the change
     * @param int $newStart the number of the first line after the change
     * @param array $oldLines
     * @param array $newLines
     *
     * @phpstan-param list<string> $oldLines
     * @phpstan-param list<string> $newLines
     */
    public function __construct(
        public readonly int $oldStart,
        public readonly int $newStart,
        public readonly array $oldLines,
        public readonly array $newLines
    ) {
    }

    /**
     * Returns the change that undoes this one.
     *
     * @return Hunk
     */
    public function reverse(): Hunk
    {
        return new Hunk($this->newStart, $this->oldStart, $this->newLines, $this->oldLines);
    }

    /**
     * Returns the number of unchanged lines before the first change.
     *
     * @return int
     */
    public function getLeadingContext(): int
    {
        $count = min(count($this->oldLines), count($this->newLines));

        for ($index = 0; $index < $count; $index++) {
            if ($this->oldLines[ $index ] !== $this->newLines[ $index ]) {
                return $index;
            }
        }

        return $count;
    }

    /**
     * Returns the number of unchanged lines after the last change.
     *
     * @return int
     */
    public function getTrailingContext(): int
    {
        $old = array_reverse($this->oldLines);
        $new = array_reverse($this->newLines);
        $count = min(count($old), count($new)) - $this->getLeadingContext();

        for ($index = 0; $index < $count; $index++) {
            if ($old[ $index ] !== $new[ $index ]) {
                return $index;
            }
        }

        return max(0, $count);
    }
}
