<?php

declare(strict_types=1);

/**
 * @author      Andreas Knollmann
 * @copyright   Copyright (c) 2014-2026 Softwareentwicklung Andreas Knollmann
 * @license     http://www.opensource.org/licenses/mit-license.php MIT
 */

namespace Infrangible\SecurityPatches\Model\Diff;

/**
 * The changes of a patch in one file.
 */
class FileDiff
{
    /**
     * @param string $path the path from the directory of Magento
     * @param bool $created whether the patch creates the file
     * @param bool $deleted whether the patch deletes the file
     * @param array $hunks
     *
     * @phpstan-param list<Hunk> $hunks
     */
    public function __construct(
        public readonly string $path,
        public readonly bool $created,
        public readonly bool $deleted,
        public readonly array $hunks
    ) {
    }

    /**
     * Returns the changes that undo these.
     *
     * @return FileDiff
     */
    public function reverse(): FileDiff
    {
        return new FileDiff(
            $this->path,
            $this->deleted,
            $this->created,
            array_map(static fn(Hunk $hunk): Hunk => $hunk->reverse(), $this->hunks)
        );
    }
}
